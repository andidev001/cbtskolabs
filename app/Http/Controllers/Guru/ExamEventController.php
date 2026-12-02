<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\ExamEvent;
use App\Models\ExamSchedule;
use App\Models\BankSoal;

class ExamEventController extends Controller
{
    public function index(Request $request)
    {
        if ($request->ajax()) {
            $data = ExamEvent::select('exam_events.*');
            return \Yajra\DataTables\Facades\DataTables::of($data)
                ->addIndexColumn()
                ->addColumn('status_label', function ($row) {
                return $row->is_active ? '<span class="badge bg-success">Aktif</span>' : '<span class="badge bg-danger">Non-Aktif</span>';
            })
                ->addColumn('action', function ($row) {
                $btn = '<div class="text-center">';
                $btn .= '<a href="' . route('guru.exam-event.show', $row->id) . '" class="btn btn-sm btn-info text-white" title="Detail" data-bs-toggle="tooltip"><i class="align-middle" data-feather="eye"></i></a>';
                $btn .= '</div>';
                return $btn;
            })
                ->rawColumns(['status_label', 'action'])
                ->make(true);
        }
        return view('guru.exam-event.index');
    }

    public function show(string $id)
    {
        $examEvent = ExamEvent::findOrFail($id);
        $schedules = ExamSchedule::with('bankSoal')
            ->where('exam_event_id', $id)
            ->latest()
            ->get();
        $bankSoals = BankSoal::where('status', true)->get();
        return view('guru.exam-event.show', compact('examEvent', 'schedules', 'bankSoals'));
    }

    public function create()
    {
        return redirect()->route('guru.exam-event.index')->with('error', 'Hanya Admin yang dapat menambahkan event ujian.');
    }

    public function store(Request $request)
    {
        return redirect()->route('guru.exam-event.index')->with('error', 'Hanya Admin yang dapat menambahkan event ujian.');
    }

    public function edit(string $id)
    {
        return redirect()->route('guru.exam-event.index')->with('error', 'Hanya Admin yang dapat mengubah event ujian.');
    }

    public function update(Request $request, string $id)
    {
        return redirect()->route('guru.exam-event.index')->with('error', 'Hanya Admin yang dapat mengubah event ujian.');
    }

    public function destroy(string $id)
    {
        return redirect()->route('guru.exam-event.index')->with('error', 'Hanya Admin yang dapat menghapus event ujian.');
    }
}
