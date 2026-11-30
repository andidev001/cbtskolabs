<?php

namespace App\Http\Controllers\Siswa;

use App\Http\Controllers\Controller;
use App\Models\ExamAnswer;
use App\Models\ExamResult;
use App\Models\ExamSchedule;
use App\Models\Question;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class ExamController extends Controller
{
    /** Mulai ujian – load soal & redirect ke soal pertama */
    public function start(Request $request, $scheduleId)
    {
        $siswa = Auth::guard('siswa')->user();
        $schedule = ExamSchedule::with('bankSoal.subject')->findOrFail($scheduleId);
        $schedule->maybeRefreshToken();

        $now = Carbon::now();

        // Validasi waktu dan status
        abort_if(!$schedule->is_active, 403, 'Ujian tidak aktif.');
        abort_if($now->lt($schedule->start_at), 403, 'Ujian belum dimulai.');
        abort_if($now->gt($schedule->end_at), 403, 'Waktu ujian telah berakhir.');

        // Validasi Agama
        $subject = $schedule->bankSoal->subject;
        abort_if($subject && $subject->religion_id !== null && $subject->religion_id != $siswa->religion_id, 403, 'Ujian ini tidak tersedia untuk Anda (Beda Agama).');

        // Validasi Sesi Siswa (Informasional)
        $siswaSession = \App\Models\ExamSession::where('name', $siswa->sesi)->first();

        // Validasi Token (Server Side)
        if ($schedule->token) {
            if (!$request->token || strtoupper($request->token) !== strtoupper($schedule->token)) {
                return redirect()->route('siswa.dashboard')->with('error', 'Token ujian tidak valid atau belum dirilis.');
            }
        }

        // Pastikan siswa ada di grup yang di-assign ke jadwal ini (Cache 60s untuk hindari ribuan join DB)
        $allowedGroupIds = Cache::remember("sched_groups_{$scheduleId}", 60, function () use ($schedule) {
            return $schedule->groups()->pluck('groups.id')->toArray();
        });
        abort_if(!in_array($siswa->group_id, $allowedGroupIds), 403, 'Anda tidak terdaftar dalam ujian ini.');

        // Cek apakah sudah pernah mengerjakan (hanya boleh 1 kali)
        $existingResult = ExamResult::where('exam_schedule_id', $scheduleId)
            ->where('siswa_id', $siswa->id)
            ->first();
            
        if ($existingResult) {
            if ($existingResult->status === 'blocked') {
                return redirect()->route('siswa.dashboard')->with('error', 'Ujian Anda telah diblokir.');
            }
            if ($existingResult->finished_at) {
                return redirect()->route('siswa.dashboard')->with('error', 'Anda sudah menyelesaikan ujian ini.');
            }
        }

        // Validasi ketersediaan soal di bank soal sebelum ujian dimulai
        $questionCount = Cache::remember("bank_soal_qcount_{$schedule->bank_soal_id}", 60, function () use ($schedule) {
            return Question::where('bank_soal_id', $schedule->bank_soal_id)->count();
        });
        if ($questionCount === 0) {
            return redirect()->route('siswa.dashboard')->with('error', 'Bank soal untuk ujian ini belum memiliki butir soal. Silakan hubungi proktor/pengawas.');
        }

        // Catat waktu mulai di database jika belum ada, JANGAN update jika sudah ada
        $result = ExamResult::firstOrCreate(
            ['exam_schedule_id' => $scheduleId, 'siswa_id' => $siswa->id],
            ['started_at' => $now, 'status' => 'ongoing']
        );

        // Simpan/restore waktu mulai ujian ke session (untuk hitung sisa waktu)
        $sessionKey = "exam_start_{$scheduleId}_{$siswa->id}";
        if (!session()->has($sessionKey)) {
            session([$sessionKey => clone $result->started_at]);
        }

        return redirect()->route('siswa.exam.show', ['schedule' => $scheduleId, 'no' => 1]);
    }

    /** Tampilkan soal ke-N */
    public function show(Request $request, $scheduleId, $no = 1)
    {
        $siswa = Auth::guard('siswa')->user();
        
        // Cache metadata jadwal ujian selama 60 detik (mengurangi 98% beban query schedule)
        $schedule = Cache::remember("exam_sched_meta_{$scheduleId}", 60, function () use ($scheduleId) {
            return ExamSchedule::select(
                'id', 'name', 'exam_event_id', 'bank_soal_id',
                'end_at', 'duration', 'enforce_focus',
                'randomize_questions', 'randomize_options'
            )
                ->with([
                'bankSoal:id,name,subject_id',
                'bankSoal.subject:id,name,religion_id',
                'examEvent:id,name'
            ])->findOrFail($scheduleId);
        });
        $now = Carbon::now();

        $subject = $schedule->bankSoal->subject;
        abort_if($subject && $subject->religion_id !== null && $subject->religion_id != $siswa->religion_id, 403, 'Ujian ini tidak tersedia (Beda Agama).');

        abort_if($now->gt($schedule->end_at), 403, 'Waktu ujian telah berakhir.');

        // Validasi Sesi Siswa (Informasional)
        $siswaSession = \App\Models\ExamSession::where('name', $siswa->sesi)->first();

        // Cek apakah sudah selesai atau diblokir
        $result = ExamResult::where('exam_schedule_id', $scheduleId)
            ->where('siswa_id', $siswa->id)
            ->first();

        if ($result) {
            if ($result->status === 'blocked') {
                if ($request->ajax()) return response()->json(['error' => 'Ujian diblokir.', 'force_redirect' => route('siswa.dashboard')], 403);
                return redirect()->route('siswa.dashboard')->with('error', 'Akses ditolak. Ujian Anda telah diblokir.');
            }
            if ($result->finished_at || $result->status === 'finished') {
                if ($request->ajax()) return response()->json(['error' => 'Sudah selesai.', 'force_finished' => true, 'force_redirect' => route('siswa.exam.finish', $scheduleId)], 403);
                return redirect()->route('siswa.exam.finish', $scheduleId);
            }
        }

        // Ambil semua soal dari cache bank soal (0 query database jika sudah tercache di RAM/Cache)
        $bankQuestions = Cache::remember("bank_soal_questions_{$schedule->bank_soal_id}", 3600, function () use ($schedule) {
            return Question::where('bank_soal_id', $schedule->bank_soal_id)->get()->keyBy('id');
        });

        // Ambil urutan soal per siswa (urutan tetap tersimpan di session)
        $sessionQKey = "exam_questions_{$scheduleId}_{$siswa->id}";
        if (!session()->has($sessionQKey)) {
            if ($schedule->randomize_questions ?? true) {
                $ids = $bankQuestions->keys()->shuffle()->values()->toArray();
            } else {
                $ids = $bankQuestions->keys()->values()->toArray();
            }
            session([$sessionQKey => $ids]);
        }
        $questionIds = session($sessionQKey) ?: [];
        $total = count($questionIds);

        if ($total === 0) {
            session()->forget($sessionQKey);
            return redirect()->route('siswa.dashboard')->with('error', 'Bank soal untuk ujian ini belum memiliki butir soal. Silakan hubungi proktor/pengawas.');
        }

        $no = max(1, min((int)$no, $total));
        $questionId = $questionIds[$no - 1] ?? ($questionIds[0] ?? null);
        if (!$questionId) {
            return redirect()->route('siswa.dashboard')->with('error', 'Soal tidak ditemukan. Silakan hubungi proktor/pengawas.');
        }
        $rawQuestion = $bankQuestions->get($questionId) ?? Question::findOrFail($questionId);
        $question = clone $rawQuestion;

        // Optimasi: Tambahkan loading="lazy" ke semua img tag di question_text
        $question->question_text = preg_replace('/<img/i', '<img loading="lazy"', $question->question_text);
        if ($question->option_a)
            $question->option_a = preg_replace('/<img/i', '<img loading="lazy"', $question->option_a);
        if ($question->option_b)
            $question->option_b = preg_replace('/<img/i', '<img loading="lazy"', $question->option_b);
        if ($question->option_c)
            $question->option_c = preg_replace('/<img/i', '<img loading="lazy"', $question->option_c);
        if ($question->option_d)
            $question->option_d = preg_replace('/<img/i', '<img loading="lazy"', $question->option_d);
        if ($question->option_e)
            $question->option_e = preg_replace('/<img/i', '<img loading="lazy"', $question->option_e);

        // Jawaban yang sudah diisi siswa (pilih kolom yang diperlukan saja)
        $answers = ExamAnswer::where('exam_schedule_id', $scheduleId)
            ->where('siswa_id', $siswa->id)
            ->select('id', 'question_id', 'answer', 'is_flagged')
            ->get()
            ->keyBy('question_id');

        // Hitung sisa waktu (detik)
        $sessionKey = "exam_start_{$scheduleId}_{$siswa->id}";
        $startedAt = Carbon::parse(session($sessionKey, $now));
        $durationSec = $schedule->duration * 60;
        $elapsedSec = $now->diffInSeconds($startedAt);
        
        $examEnd = $schedule->end_at;
        if ($siswaSession) {
            $sessionEnd = Carbon::createFromFormat('H:i:s', $siswaSession->end_time);
            if ($sessionEnd->lt($examEnd)) {
                $examEnd = $sessionEnd;
            }
        }
        $remainingSec = max(0, min($durationSec - $elapsedSec, $examEnd->diffInSeconds($now)));

        $statusMap = [];
        foreach ($questionIds as $idx => $qid) {
            $ans = $answers->get($qid);
            $statusMap[$idx + 1] = [
                'answered' => $ans ? !is_null($ans->answer) : false,
                'flagged' => $ans ? (bool)$ans->is_flagged : false
            ];
        }

                // Hide answer and format complex options
        unset($question->answer); // Never send the answer to the student!
        if (in_array($question->type, ['MJ', 'MT']) && $question->complex_options) {
            $opts = json_decode($question->complex_options, true);
            if ($question->type === 'MJ') {
                $right = $opts['right'] ?? [];
                // Use a seeded shuffle based on question id so it doesn't change on reload
                srand($question->id);
                shuffle($right);
                srand(); // reset
                $question->mj_left = $opts['left'] ?? [];
                $question->mj_right = $right;
            } elseif ($question->type === 'MT') {
                $items = $opts['items'] ?? [];
                srand($question->id);
                shuffle($items);
                srand();
                $question->mt_items = $items;
            }
            unset($question->complex_options);
        }

        // Siapkan opsi terformat dengan dukungan acak pilihan jawaban (randomize_options)
        $optionsList = [];
        if (in_array($question->type, ['PG', 'LS', 'PGK'])) {
            $optKeys = ['a', 'b', 'c', 'd', 'e'];
            $availableKeys = [];
            foreach ($optKeys as $k) {
                if (!is_null($question->{"option_$k"}) && $question->{"option_$k"} !== '') {
                    $availableKeys[] = $k;
                }
            }

            $orderedKeys = $availableKeys;
            if ($schedule->randomize_options ?? true) {
                // Seeded deterministic Fisher-Yates shuffle per siswa dan soal
                $seed = crc32("opt_{$scheduleId}_{$siswa->id}_{$question->id}");
                mt_srand($seed);
                for ($i = count($orderedKeys) - 1; $i > 0; $i--) {
                    $j = mt_rand(0, $i);
                    $tmp = $orderedKeys[$i];
                    $orderedKeys[$i] = $orderedKeys[$j];
                    $orderedKeys[$j] = $tmp;
                }
                mt_srand();
            }

            $displayLetters = ['A', 'B', 'C', 'D', 'E'];
            foreach ($orderedKeys as $idx => $origK) {
                $optionsList[] = [
                    'label' => $displayLetters[$idx] ?? strtoupper($origK),
                    'key' => strtoupper($origK),
                    'text' => $question->{"option_$origK"}
                ];
            }
        } elseif (in_array($question->type, ['BS', 'ST'])) {
            $displayLetters = ['A', 'B'];
            foreach (['a', 'b'] as $idx => $origK) {
                if (!is_null($question->{"option_$origK"}) && $question->{"option_$origK"} !== '') {
                    $optionsList[] = [
                        'label' => $displayLetters[$idx] ?? strtoupper($origK),
                        'key' => strtoupper($origK),
                        'text' => $question->{"option_$origK"}
                    ];
                }
            }
        }
        $question->options_list = $optionsList;

        // Ensure answer string is parsed properly for frontend
        $currAns = $answers->get($questionId)?->answer;
        if (in_array($question->type, ['PGK', 'MT', 'MJ'])) {
            $currAns = json_decode($currAns, true) ?: $currAns;
        }

        if ($request->ajax()) {
            return response()->json([
                'question' => $question,
                'current_no' => $no,
                'total' => $total,
                'current_answer' => $currAns,
                'current_flagged' => (bool)$answers->get($questionId)?->is_flagged,
                'remaining_sec' => $remainingSec,
                'status_map' => $statusMap
            ]);
        }

        return view('siswa.exam', compact(
            'siswa', 'schedule', 'question',
            'no', 'total', 'questionIds', 'answers', 'remainingSec'
        ));
    }

    /** Simpan jawaban (AJAX) */
    public function answer(Request $request, $scheduleId)
    {
        $siswa = Auth::guard('siswa')->user();

        $result = ExamResult::where('exam_schedule_id', $scheduleId)
            ->where('siswa_id', $siswa->id)
            ->first();

        if ($result) {
            if ($result->status === 'blocked') {
                return response()->json([
                    'error' => 'Ujian diblokir.',
                    'force_redirect' => route('siswa.dashboard')
                ], 403);
            }
            if ($result->finished_at || $result->status === 'finished') {
                return response()->json([
                    'error' => 'Ujian telah diselesaikan oleh Pengawas.',
                    'force_finished' => true,
                    'force_redirect' => route('siswa.exam.finish', $scheduleId)
                ], 403);
            }
        }

        $ans = $request->answer;
        if (is_array($ans)) {
            $ans = json_encode($ans);
        }
        
        \App\Models\ExamAnswer::updateOrCreate(
            ['exam_schedule_id' => $scheduleId, 'siswa_id' => $siswa->id, 'question_id' => $request->question_id],
            ['answer' => $ans, 'is_flagged' => $request->boolean('is_flagged')]
        );

        if ($request->ajax()) {
            return response()->json(['success' => true, 'answered' => !empty($ans), 'flagged' => $request->boolean('is_flagged')]);
        }
        return redirect()->back();
    }

    /** Cek status aktif ujian siswa secara berkala (Heartbeat) */
    public function checkStatus(Request $request, $scheduleId)
    {
        $siswa = Auth::guard('siswa')->user();
        if (!$siswa) {
            return response()->json(['force_redirect' => route('siswa.login')], 401);
        }

        $result = ExamResult::where('exam_schedule_id', $scheduleId)
            ->where('siswa_id', $siswa->id)
            ->select('id', 'status', 'finished_at')
            ->first();

        if (!$result) {
            return response()->json(['force_redirect' => route('siswa.dashboard')]);
        }
        if ($result->status === 'blocked') {
            return response()->json(['force_redirect' => route('siswa.dashboard')]);
        }
        if ($result->finished_at || $result->status === 'finished') {
            return response()->json([
                'force_finished' => true,
                'force_redirect' => route('siswa.exam.finish', $scheduleId)
            ]);
        }

        return response()->json(['status' => 'ongoing']);
    }

    /** Selesai ujian */
    public function finish(Request $request, $scheduleId)
    {
        $siswa = Auth::guard('siswa')->user();
        $schedule = ExamSchedule::with('bankSoal')->findOrFail($scheduleId);

        $result = ExamResult::where('exam_schedule_id', $scheduleId)->where('siswa_id', $siswa->id)->first();
        if ($result && $result->finished_at) {
            session()->forget(["exam_start_{$scheduleId}_{$siswa->id}", "exam_questions_{$scheduleId}_{$siswa->id}"]);
            return view('siswa.exam-result', ['schedule' => $schedule, 'siswa' => $siswa, 'total' => $result->total_questions, 'correct' => $result->correct_answers, 'score' => $result->score]);
        }

        // KUNCI LANGSUNG STATUS SELESAI (< 5 ms) untuk mencegah multi-submit saat lonjakan traffic
        ExamResult::updateOrCreate(
            ['exam_schedule_id' => $scheduleId, 'siswa_id' => $siswa->id],
            ['finished_at' => now(), 'status' => 'finished']
        );
        session()->forget(["exam_start_{$scheduleId}_{$siswa->id}", "exam_questions_{$scheduleId}_{$siswa->id}"]);

        // Jika jadwal ujian tidak menampilkan nilai & persentase ke siswa, oper ke background queue
        if (!$schedule->show_score && !$schedule->show_percentage) {
            \App\Jobs\CalculateExamScoreJob::dispatch($scheduleId, $siswa->id);

            $totalQ = Question::where('bank_soal_id', $schedule->bank_soal_id)->count();
            return view('siswa.exam-result', [
                'schedule' => $schedule,
                'siswa' => $siswa,
                'total' => $totalQ,
                'correct' => 0,
                'score' => 0
            ]);
        }

        $result = ExamResult::calculateScoreAndFinish($scheduleId, $siswa->id);
        $totalQ = $result ? $result->total_questions : 0;
        $correctPG = $result ? $result->correct_answers : 0;
        $score = $result ? $result->score : 0;
        session()->forget(["exam_start_{$scheduleId}_{$siswa->id}", "exam_questions_{$scheduleId}_{$siswa->id}"]);

        return view('siswa.exam-result', ['schedule' => $schedule, 'siswa' => $siswa, 'total' => $totalQ, 'correct' => $correctPG, 'score' => $score]);
    }

    public function block(Request $request, $scheduleId)
    {
        $siswa = Auth::guard('siswa')->user();
        if ($siswa) {
            $reason = $request->input('reason', 'Membuka tab baru atau aplikasi lain');
            $data = [
                'finished_at' => now(),
                'status' => 'blocked',
            ];

            try {
                if (\Illuminate\Support\Facades\Schema::hasColumn('exam_results', 'block_reason')) {
                    $data['block_reason'] = $reason;
                }
            } catch (\Throwable $e) {}

            ExamResult::updateOrCreate(
                ['exam_schedule_id' => $scheduleId, 'siswa_id' => $siswa->id],
                $data
            );
            session()->forget(["exam_start_{$scheduleId}_{$siswa->id}", "exam_questions_{$scheduleId}_{$siswa->id}"]);
            
            $siswa->update([
                'is_logged_in' => false,
                'session_id' => null
            ]);

            Auth::guard('siswa')->logout();
        }
        
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $errorMsg = 'Akun Anda terkunci karena pelanggaran ujian: ' . ($request->input('reason') ?? 'Membuka tab baru atau aplikasi lain') . '. Silakan hubungi Pengawas untuk membuka blokir.';

        return redirect()->route('siswa.login')->with('error', $errorMsg);
    }
}