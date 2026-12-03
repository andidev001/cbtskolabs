<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\BankSoal;
use App\Models\Guru;
use App\Models\Subject;
use App\Models\Question;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\SimpleType\Jc;

class BankSoalController extends Controller
{
    public function index(Request $request)
    {
        if ($request->ajax()) {
            $data = BankSoal::with(['subject', 'guru'])->withCount('questions');
            return \Yajra\DataTables\Facades\DataTables::of($data)
                ->addIndexColumn()
                ->addColumn('subject_name', function ($row) {
                return $row->subject->name ?? '-';
            })
                ->addColumn('guru_name', function ($row) {
                return $row->guru ? $row->guru->name : '<span class="text-muted small">Semua Guru / Admin</span>';
            })
                ->addColumn('status_label', function ($row) {
                $checked = $row->status ? 'checked' : '';
                return '<div class="form-check form-switch d-flex justify-content-center">
                                <input class="form-check-input toggle-status" type="checkbox" data-id="' . $row->id . '" ' . $checked . '>
                            </div>';
            })
                ->addColumn('action', function ($row) {
                $btn = '<div class="text-center text-nowrap">';
                $btn .= '<a href="' . route('admin.bank-soal.show', $row->id) . '" class="btn btn-sm btn-info text-white me-1"><i class="align-middle" data-feather="plus"></i> Soal</a>';
                $btn .= '<a href="' . route('admin.bank-soal.export-word', $row->id) . '" class="btn btn-sm btn-success text-white me-1" title="Download Soal (Word)" data-bs-toggle="tooltip"><i class="align-middle" data-feather="download"></i></a>';
                $btn .= '<button type="button" class="btn btn-sm btn-warning text-white me-1 btn-copy-bank" title="Salin ke Guru Lain" data-bs-toggle="tooltip" '
                    . 'data-id="' . $row->id . '" '
                    . 'data-code="' . htmlspecialchars($row->code, ENT_QUOTES) . '" '
                    . 'data-name="' . htmlspecialchars($row->name, ENT_QUOTES) . '" '
                    . 'data-subject="' . htmlspecialchars($row->subject->name ?? '-', ENT_QUOTES) . '" '
                    . 'data-questions="' . (int) $row->questions_count . '">'
                    . '<i class="align-middle" data-feather="copy"></i></button>';
                $btn .= '<a href="' . route('admin.bank-soal.edit', $row->id) . '" class="btn btn-sm btn-primary me-1" title="Edit" data-bs-toggle="tooltip"><i class="align-middle" data-feather="edit-2"></i></a>';
                $btn .= '<form action="' . route('admin.bank-soal.destroy', $row->id) . '" method="POST" class="d-inline">
                                    ' . csrf_field() . '
                                    ' . method_field('DELETE') . '
                                    <button type="submit" class="btn btn-sm btn-danger btn-delete"  title="Hapus"><i class="align-middle" data-feather="trash-2"></i></button>
                                </form>';
                $btn .= '</div>';
                return $btn;
            })
                ->rawColumns(['guru_name', 'status_label', 'action'])
                ->make(true);
        }
        $gurus = Guru::where('is_active', true)->with('subjects')->orderBy('name')->get();
        return view('admin.bank-soal.index', compact('gurus'));
    }

    public function create()
    {
        $subjects = Subject::all();
        $gurus = Guru::where('is_active', true)->orderBy('name')->get();
        return view('admin.bank-soal.create', compact('subjects', 'gurus'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'subject_id' => 'required|exists:subjects,id',
            'guru_id' => 'nullable|exists:gurus,id',
            'code' => 'required|unique:bank_soals,code',
            'name' => 'required',
            'pg_count' => 'nullable|numeric|min:0', 'pg_percent' => 'nullable|numeric|min:0',
            'pgk_count' => 'nullable|numeric|min:0', 'pgk_percent' => 'nullable|numeric|min:0',
            'ls_count' => 'nullable|numeric|min:0', 'ls_percent' => 'nullable|numeric|min:0',
            'mj_count' => 'nullable|numeric|min:0', 'mj_percent' => 'nullable|numeric|min:0',
            'is_count' => 'nullable|numeric|min:0', 'is_percent' => 'nullable|numeric|min:0',
            'ur_count' => 'nullable|numeric|min:0', 'ur_percent' => 'nullable|numeric|min:0',
            'mt_count' => 'nullable|numeric|min:0', 'mt_percent' => 'nullable|numeric|min:0',
            'bs_count' => 'nullable|numeric|min:0', 'bs_percent' => 'nullable|numeric|min:0',
            'st_count' => 'nullable|numeric|min:0', 'st_percent' => 'nullable|numeric|min:0',
            'status' => 'nullable|boolean',
        ]);

        $data = $request->all();
        foreach (['pg', 'pgk', 'ls', 'mj', 'is', 'ur', 'mt', 'bs', 'st'] as $tKey) {
            $data["{$tKey}_count"] = $request->input("{$tKey}_count") ?: 0;
            $data["{$tKey}_percent"] = $request->input("{$tKey}_percent") ?: 0;
        }
        $data['guru_id'] = $request->input('guru_id') ?: null;
        $data['status'] = $request->has('status') ? 1 : 0;

        BankSoal::create($data);

        return redirect()->route('admin.bank-soal.index')->with('success', 'Bank Soal berhasil dibuat.');
    }

    public function show(string $id)
    {
        $bankSoal = BankSoal::with(['subject', 'questions'])->findOrFail($id);
        return view('admin.bank-soal.show', compact('bankSoal'));
    }

    public function edit(string $id)
    {
        $bankSoal = BankSoal::findOrFail($id);
        $subjects = Subject::all();
        $gurus = Guru::where('is_active', true)->orderBy('name')->get();
        return view('admin.bank-soal.edit', compact('bankSoal', 'subjects', 'gurus'));
    }

    public function update(Request $request, string $id)
    {
        $bankSoal = BankSoal::findOrFail($id);

        $request->validate([
            'subject_id' => 'required|exists:subjects,id',
            'guru_id' => 'nullable|exists:gurus,id',
            'code' => 'required|unique:bank_soals,code,' . $id,
            'name' => 'required',
            'pg_count' => 'nullable|numeric|min:0', 'pg_percent' => 'nullable|numeric|min:0',
            'pgk_count' => 'nullable|numeric|min:0', 'pgk_percent' => 'nullable|numeric|min:0',
            'ls_count' => 'nullable|numeric|min:0', 'ls_percent' => 'nullable|numeric|min:0',
            'mj_count' => 'nullable|numeric|min:0', 'mj_percent' => 'nullable|numeric|min:0',
            'is_count' => 'nullable|numeric|min:0', 'is_percent' => 'nullable|numeric|min:0',
            'ur_count' => 'nullable|numeric|min:0', 'ur_percent' => 'nullable|numeric|min:0',
            'mt_count' => 'nullable|numeric|min:0', 'mt_percent' => 'nullable|numeric|min:0',
            'bs_count' => 'nullable|numeric|min:0', 'bs_percent' => 'nullable|numeric|min:0',
            'st_count' => 'nullable|numeric|min:0', 'st_percent' => 'nullable|numeric|min:0',
            'status' => 'nullable|boolean',
        ]);

        $data = $request->all();
        foreach (['pg', 'pgk', 'ls', 'mj', 'is', 'ur', 'mt', 'bs', 'st'] as $tKey) {
            $data["{$tKey}_count"] = $request->input("{$tKey}_count") ?: 0;
            $data["{$tKey}_percent"] = $request->input("{$tKey}_percent") ?: 0;
        }
        $data['guru_id'] = $request->input('guru_id') ?: null;
        $data['status'] = $request->has('status') ? 1 : 0;

        $bankSoal->update($data);

        return redirect()->route('admin.bank-soal.index')->with('success', 'Bank Soal berhasil diperbarui.');
    }

    public function toggleStatus(Request $request, string $id)
    {
        $bankSoal = BankSoal::findOrFail($id);
        $bankSoal->update(['status' => !$bankSoal->status]);

        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Status Bank Soal berhasil diubah.'
            ]);
        }

        return redirect()->back()->with('success', 'Status Bank Soal berhasil diubah.');
    }

    public function duplicate(Request $request, string $id)
    {
        $source = BankSoal::with('questions')->findOrFail($id);

        $request->validate([
            'guru_id' => 'nullable|exists:gurus,id',
            'code' => 'required|string|max:255|unique:bank_soals,code',
            'name' => 'required|string|max:255',
        ], [
            'code.unique' => 'Kode Bank Soal sudah digunakan. Silakan gunakan kode lain.',
        ]);

        return \Illuminate\Support\Facades\DB::transaction(function () use ($source, $request) {
            $newBank = $source->replicate();
            $newBank->code = trim($request->code);
            $newBank->name = trim($request->name);
            $newBank->guru_id = $request->input('guru_id') ?: null;
            $newBank->save();

            // Pastikan jika disalin ke guru tertentu, mata pelajaran pada bank soal tersebut otomatis terhubung ke guru tujuan
            if ($newBank->guru_id && $newBank->subject_id) {
                $targetGuru = Guru::find($newBank->guru_id);
                if ($targetGuru) {
                    $targetGuru->subjects()->syncWithoutDetaching([$newBank->subject_id]);
                }
            }

            foreach ($source->questions as $q) {
                $newQ = $q->replicate();
                $newQ->bank_soal_id = $newBank->id;
                $newQ->save();
            }

            return redirect()->route('admin.bank-soal.index')
                ->with('success', 'Bank Soal "' . $source->name . '" (' . $source->questions->count() . ' soal) berhasil disalin menjadi "' . $newBank->name . '".');
        });
    }

    public function importWord(string $bankSoalId)
    {
        $bankSoal = BankSoal::findOrFail($bankSoalId);
        return view('admin.bank-soal.import', compact('bankSoal'));
    }

    public function processImportWord(Request $request, string $bankSoalId)
    {
        $bankSoal = BankSoal::findOrFail($bankSoalId);

        $request->validate([
            'file' => 'required|file|mimes:docx|max:20480',
            'format' => 'required'
        ]);

        try {
            $file = $request->file('file');
            $path = $file->getRealPath();

            $targetDir = public_path('uploads/questions');
            if (!file_exists($targetDir)) {
                @mkdir($targetDir, 0775, true);
            }

            $mediaByTarget = [];
            $orderedImages = [];
            $rIdToUrl = [];
            $documentXml = '';
            $relsXml = '';

            $zip = new \ZipArchive();
            if ($zip->open($path) === TRUE) {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $entry = $zip->getNameIndex($i);
                    if (strpos($entry, 'word/media/') === 0) {
                        $imageName = basename($entry);
                        $imageData = $zip->getFromIndex($i);
                        $extension = strtolower(pathinfo($imageName, PATHINFO_EXTENSION)) ?: 'png';

                        $newName = uniqid('word_img_') . '.' . $extension;
                        file_put_contents($targetDir . '/' . $newName, $imageData);
                        $imgUrl = '/uploads/questions/' . $newName;

                        $relTarget = substr($entry, strlen('word/')); // e.g. media/image1.png
                        $mediaByTarget[$relTarget] = $imgUrl;
                        $mediaByTarget[$imageName] = $imgUrl;
                        $orderedImages[] = $imgUrl;
                    }
                }

                $relsContent = $zip->getFromName('word/_rels/document.xml.rels');
                if ($relsContent !== false) {
                    $relsXml = $relsContent;
                }
                $docContent = $zip->getFromName('word/document.xml');
                if ($docContent !== false) {
                    $documentXml = $docContent;
                }
                $zip->close();
            }

            if ($relsXml) {
                if (preg_match_all('/<Relationship\b[^>]*>/i', $relsXml, $relTags)) {
                    foreach ($relTags[0] as $tag) {
                        $id = null;
                        $target = null;
                        if (preg_match('/\bId=["\']([^"\']+)["\']/i', $tag, $mId)) {
                            $id = $mId[1];
                        }
                        if (preg_match('/\bTarget=["\']([^"\']+)["\']/i', $tag, $mTarget)) {
                            $target = ltrim($mTarget[1], '/');
                            if (strpos($target, 'word/') === 0) {
                                $target = substr($target, 5);
                            }
                        }
                        if ($id && $target) {
                            if (isset($mediaByTarget[$target])) {
                                $rIdToUrl[$id] = $mediaByTarget[$target];
                            } elseif (isset($mediaByTarget[basename($target)])) {
                                $rIdToUrl[$id] = $mediaByTarget[basename($target)];
                            }
                        }
                    }
                }
            }

            $fullText = '';
            $fallbackImgIndex = 0;

            if ($documentXml) {
                // Remove mc:Fallback blocks so duplicate VML fallback images/text are not processed twice
                $cleanXml = preg_replace('/<mc:Fallback\b[\s\S]*?<\/mc:Fallback>/i', '', $documentXml);
                // Remove deleted track-changes text and field instructions
                $cleanXml = preg_replace('/<w:(?:delText|instrText)\b[\s\S]*?<\/w:(?:delText|instrText)>/i', '', $cleanXml);
                // Convert Word Equations (<m:oMath>) into inline LaTeX \( ... \)
                $cleanXml = \App\Support\WordMathConverter::convertOmmlInXml($cleanXml);

                // Replace <w:drawing>, <w:pict>, <w:object>, <a:blip>, <v:imagedata> blocks with image placeholders
                $cleanXml = preg_replace_callback('/<w:(?:drawing|pict|object)\b[\s\S]*?<\/w:(?:drawing|pict|object)>|<a:blip\b[^>]*\/?>|<v:imagedata\b[^>]*\/?>/i', function ($m) use ($rIdToUrl, $orderedImages, &$fallbackImgIndex) {
                    $block = $m[0];
                    $url = '';
                    if (preg_match('/\b(?:r:embed|r:id|o:relid)=["\']([^"\']+)["\']/i', $block, $rm)) {
                        $rId = $rm[1];
                        if (isset($rIdToUrl[$rId])) {
                            $url = $rIdToUrl[$rId];
                        }
                    }
                    if (!$url && isset($orderedImages[$fallbackImgIndex])) {
                        $url = $orderedImages[$fallbackImgIndex];
                    }
                    $fallbackImgIndex++;
                    if ($url) {
                        return '<w:t>[[IMG_URL:' . $url . ']]</w:t>';
                    }
                    return '';
                }, $cleanXml);

                // Convert line breaks and tabs inside paragraphs
                $cleanXml = preg_replace('/<w:(?:br|cr)\b[^>]*\/?>/i', "<w:t>\n</w:t>", $cleanXml);
                $cleanXml = preg_replace('/<w:tab\b[^>]*\/?>/i', '<w:t> </w:t>', $cleanXml);

                if (preg_match_all('/<w:p(?:\s[^>]*)?>[\s\S]*?<\/w:p>/i', $cleanXml, $pMatches)) {
                    foreach ($pMatches[0] as $pXml) {
                        $pText = '';
                        if (preg_match_all('/<w:t(?:\s[^>]*)?>([\s\S]*?)<\/w:t>/i', $pXml, $tMatches)) {
                            $pText = html_entity_decode(implode('', $tMatches[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
                        }
                        // Replace [[IMG_URL:...]] with <img> tag
                        $pText = preg_replace_callback('/\[\[IMG_URL:([^\]]+)\]\]/', function ($im) {
                            return '<img src="' . $im[1] . '" class="img-fluid my-2 d-block" style="max-width: 100%; height: auto;">';
                        }, $pText);

                        // If Word placed an anchored image before a prefix like S:1) or A:) in the same paragraph, move the prefix to the front
                        if (preg_match('/^((?:\s*<img[^>]+>\s*)+)((?:TIPE:\s*[a-zA-Z]+\s*)?(?:S:\d+\)|[A-E]:\)|KIRI:\)|KANAN:\)|ITEM:\)|JAWAB:|LEVEL:).*)$/is', trim($pText), $pm)) {
                            $pText = $pm[2] . "\n" . trim($pm[1]);
                        }

                        if (trim($pText) !== '') {
                            $fullText .= $pText . "\n";
                        }
                    }
                }
            }

            // Fallback to PhpWord if document.xml yielded empty text
            if (trim($fullText) === '') {
                $phpWord = IOFactory::load($path);
                $extractElement = function ($el) use (&$extractElement, &$fullText) {
                    if ($el instanceof \PhpOffice\PhpWord\Element\Image) {
                        $fullText .= "[IMAGE_PLACEHOLDER]";
                    } elseif (method_exists($el, 'getElements')) {
                        foreach ($el->getElements() as $child) {
                            $extractElement($child);
                        }
                    } elseif (method_exists($el, 'getText')) {
                        $txt = $el->getText();
                        if (is_string($txt)) {
                            $fullText .= $txt;
                        }
                    }
                };
                foreach ($phpWord->getSections() as $section) {
                    foreach ($section->getElements() as $element) {
                        $extractElement($element);
                        $fullText .= "\n";
                    }
                }
                if (strpos($fullText, '[IMAGE_PLACEHOLDER]') !== false && !empty($orderedImages)) {
                    $imgIndex = 0;
                    $fullText = preg_replace_callback('/\[IMAGE_PLACEHOLDER\]/', function () use ($orderedImages, &$imgIndex) {
                        $url = $orderedImages[$imgIndex] ?? '';
                        $imgIndex++;
                        return $url ? '<img src="' . $url . '" class="img-fluid my-2 d-block" style="max-width: 100%; height: auto;">' : '';
                    }, $fullText);
                }
            }

            $fullText = preg_replace('/TIPE:\s*(Pilihan\s*Ganda\s*Kompleks|PG\s*Kompleks|Pilihan\s*Ganda|Listening|Menjodohkan|Isian\s*Singkat|Uraian\s*\/\s*Essay|Uraian|Essay|Mengurutkan|Benar\s*\/\s*Salah|Benar\s*Salah|Setuju\s*\/\s*Tidak(?:\s*Setuju)?|Setuju\s*Tidak|PGK|PG|LS|MJ|MT|BS|ST|IS|UR)/i', '###TIPE:$1###', $fullText);
            
            // Because TIPE might appear *before* S:X), we should split by S:X) but include the TIPE if it's there.
            $questionBlocks = preg_split('/(###TIPE:[^#]+###\s*)?S:\d+\)/i', $fullText, -1, PREG_SPLIT_DELIM_CAPTURE);
            $importedCount = 0;

            $blocks = [];
            $currentType = 'PG';
            
            $normalizeWordType = function (string $raw): string {
                $t = strtoupper(trim(preg_replace('/\s+/', ' ', $raw)));
                if (in_array($t, ['PGK', 'PG KOMPLEKS', 'PILIHAN GANDA KOMPLEKS'], true)) return 'PGK';
                if (in_array($t, ['PG', 'PILIHAN GANDA'], true)) return 'PG';
                if (in_array($t, ['LS', 'LISTENING'], true)) return 'LS';
                if (in_array($t, ['MJ', 'MENJODOHKAN'], true)) return 'MJ';
                if (in_array($t, ['IS', 'ISIAN SINGKAT'], true)) return 'IS';
                if (in_array($t, ['UR', 'ESSAY', 'URAIAN', 'URAIAN / ESSAY'], true)) return 'UR';
                if (in_array($t, ['MT', 'MENGURUTKAN'], true)) return 'MT';
                if (in_array($t, ['BS', 'BENAR / SALAH', 'BENAR SALAH'], true)) return 'BS';
                if (in_array($t, ['ST', 'SETUJU / TIDAK', 'SETUJU / TIDAK SETUJU', 'SETUJU TIDAK'], true)) return 'ST';
                return $t;
            };

            foreach ($questionBlocks as $idx => $block) {
                $block = trim($block);
                if ($block == '') continue;
                
                if (preg_match('/^###TIPE:([^#]+)###$/', $block, $m)) {
                    $currentType = $normalizeWordType($m[1]);
                } else {
                    if ($idx === 0) {
                        // Preamble text before the first S:1)
                        if (preg_match('/###TIPE:([^#]+)###\s*$/s', $block, $endM)) {
                            $currentType = $normalizeWordType($endM[1]);
                        }
                        continue;
                    }
                    // Check if block also contains an inline ###TIPE:...### on a later line
                    if (preg_match('/###TIPE:([^#]+)###/', $block, $im)) {
                        // Do not consume next question's TIPE tag if it was at the very end of the block
                        if (preg_match('/^(.*?)###TIPE:([^#]+)###\s*$/s', $block, $endM)) {
                            $blocks[] = ['type' => $currentType, 'content' => trim($endM[1])];
                            $currentType = $normalizeWordType($endM[2]);
                            continue;
                        }
                    }
                    $blocks[] = ['type' => $currentType, 'content' => $block];
                    $currentType = 'PG'; // reset default
                }
            }

            foreach ($blocks as $qBlock) {
                $lines = explode("\n", trim($qBlock['content']));
                $questionData = [
                    'bank_soal_id' => $bankSoal->id,
                    'type' => $qBlock['type'],
                    'cognitive_level' => null,
                    'layout' => 'v'
                ];

                $questionBody = '';
                $currentOption = null;
                
                $mjLeft = [];
                $mjRight = [];
                $mtItems = [];

                foreach ($lines as $line) {
                    $line = trim($line);
                    if ($line == '') continue;

                    if (preg_match('/^LEVEL:\s*(C[1-6]|L[1-3])/i', $line, $matches)) {
                        $questionData['cognitive_level'] = strtoupper(trim($matches[1]));
                    }
                    elseif (preg_match('/^A:\)/i', $line)) {
                        $questionData['option_a'] = trim(substr($line, 3));
                        $currentOption = 'option_a';
                    }
                    elseif (preg_match('/^B:\)/i', $line)) {
                        $questionData['option_b'] = trim(substr($line, 3));
                        $currentOption = 'option_b';
                    }
                    elseif (preg_match('/^C:\)/i', $line)) {
                        $questionData['option_c'] = trim(substr($line, 3));
                        $currentOption = 'option_c';
                    }
                    elseif (preg_match('/^D:\)/i', $line)) {
                        $questionData['option_d'] = trim(substr($line, 3));
                        $currentOption = 'option_d';
                    }
                    elseif (preg_match('/^E:\)/i', $line)) {
                        $questionData['option_e'] = trim(substr($line, 3));
                        $currentOption = 'option_e';
                    }
                    elseif (preg_match('/^KIRI:\)/i', $line)) {
                        $mjLeft[] = trim(substr($line, 6));
                        $currentOption = 'mj_left';
                    }
                    elseif (preg_match('/^KANAN:\)/i', $line)) {
                        $mjRight[] = trim(substr($line, 7));
                        $currentOption = 'mj_right';
                    }
                    elseif (preg_match('/^ITEM:\)/i', $line)) {
                        $mtItems[] = trim(substr($line, 6));
                        $currentOption = 'mt_item';
                    }
                    elseif (preg_match('/^JAWAB:\s*(.*)/i', $line, $matches)) {
                        $ansRaw = trim($matches[1]);
                        
                        if ($questionData['type'] === 'PGK') {
                            // parse "A, B, C" or "A;C" to ["a", "b", "c"]
                            $arr = preg_split('/[,;\s]+/', $ansRaw, -1, PREG_SPLIT_NO_EMPTY);
                            $arr = array_map(fn($v) => strtolower(substr(trim($v), 0, 1)), $arr);
                            $questionData['answer'] = json_encode(array_values(array_unique(array_filter($arr))));
                        } else if ($questionData['type'] === 'BS') {
                            if (stripos($ansRaw, 'salah') !== false || strtolower($ansRaw) === 'b' || strtolower($ansRaw) === 's') {
                                $questionData['answer'] = 'b';
                            } else {
                                $questionData['answer'] = 'a';
                            }
                        } else if ($questionData['type'] === 'ST') {
                            if (stripos($ansRaw, 'tidak') !== false || strtolower($ansRaw) === 'b' || strtolower($ansRaw) === 'ts' || strtolower($ansRaw) === 't') {
                                $questionData['answer'] = 'b';
                            } else {
                                $questionData['answer'] = 'a';
                            }
                        } else if (in_array($questionData['type'], ['PG', 'LS'], true)) {
                            $questionData['answer'] = strtolower(substr($ansRaw, 0, 1));
                        } else {
                            $questionData['answer'] = $ansRaw;
                        }
                        $currentOption = 'answer';
                    }
                    else {
                        if (!isset($questionData['option_a']) && empty($mjLeft) && empty($mtItems) && !isset($questionData['answer'])) {
                            $sep = (strpos($line, '<img') === 0 || !$questionBody) ? "" : "<br>";
                            $questionBody .= $sep . $line;
                        }
                        else if ($currentOption == 'option_a') $questionData['option_a'] .= " " . $line;
                        else if ($currentOption == 'option_b') $questionData['option_b'] .= " " . $line;
                        else if ($currentOption == 'option_c') $questionData['option_c'] .= " " . $line;
                        else if ($currentOption == 'option_d') $questionData['option_d'] .= " " . $line;
                        else if ($currentOption == 'option_e') $questionData['option_e'] .= " " . $line;
                        else if ($currentOption == 'answer') $questionData['answer'] .= " " . $line;
                        else if ($currentOption == 'mj_left' && count($mjLeft) > 0) $mjLeft[count($mjLeft)-1] .= " " . $line;
                        else if ($currentOption == 'mj_right' && count($mjRight) > 0) $mjRight[count($mjRight)-1] .= " " . $line;
                        else if ($currentOption == 'mt_item' && count($mtItems) > 0) $mtItems[count($mtItems)-1] .= " " . $line;
                    }
                }

                if ($questionBody) {
                    $questionData['question_text'] = $questionBody;
                    
                    // Finalize BS/ST options
                    if ($questionData['type'] === 'BS') {
                        $questionData['option_a'] = 'Benar';
                        $questionData['option_b'] = 'Salah';
                    } else if ($questionData['type'] === 'ST') {
                        $questionData['option_a'] = 'Setuju';
                        $questionData['option_b'] = 'Tidak Setuju';
                    }
                    
                    // Finalize Complex Options
                    if ($questionData['type'] === 'MJ') {
                        $questionData['complex_options'] = json_encode([
                            'left' => $mjLeft,
                            'right' => $mjRight
                        ]);
                    } else if ($questionData['type'] === 'MT') {
                        $questionData['complex_options'] = json_encode([
                            'items' => $mtItems
                        ]);
                    }

                    Question::create($questionData);
                    $importedCount++;
                }
            }

            if ($importedCount > 0) {
                \Illuminate\Support\Facades\Cache::forget("bank_soal_questions_{$bankSoal->id}");
                return redirect()->route('admin.bank-soal.show', $bankSoal->id)
                    ->with('success', "Berhasil mengimpor $importedCount soal dari file Word (termasuk deteksi gambar & rumus).");
            }
            else {
                return redirect()->back()
                    ->with('error', "Gagal mengimpor soal. Pastikan format file sesuai dengan template.");
            }

        }
        catch (\Exception $e) {
            return redirect()->back()
                ->with('error', "Terjadi kesalahan saat memproses file: " . $e->getMessage());
        }
    }

    public function downloadTemplateWord()
    {
        $phpWord = new PhpWord();
        $section = $phpWord->addSection();

        $section->addText('PANDUAN IMPORT SOAL SKOLABS CBT', ['bold' => true, 'size' => 14], ['alignment' => Jc::CENTER]);
        $section->addText('1. Jangan mengubah format S:X) untuk nomor soal.');
        $section->addText('2. Secara default soal dianggap PG. Untuk tipe lain, tambahkan TIPE: [Jenis] di atas nomor soal.');
        $section->addText('3. Jenis TIPE yang didukung (9 Tipe Soal): PG, PGK, LS, MJ, IS, UR, MT, BS, ST.');
        $section->addText('4. Anda juga bisa menambahkan Level Kognitif dengan format LEVEL: C1 (hingga C6) di bawah nomor soal.');
        $section->addTextBreak(1);

        $section->addText('TIPE: PG');
        $section->addText('S:1) Ini adalah contoh soal Pilihan Ganda biasa.');
        $section->addText('LEVEL: C2');
        $section->addText('A:) Pilihan Pertama');
        $section->addText('B:) Pilihan Kedua');
        $section->addText('C:) Pilihan Ketiga');
        $section->addText('D:) Pilihan Keempat');
        $section->addText('E:) Pilihan Kelima');
        $section->addText('JAWAB: B');
        $section->addTextBreak(1);

        $section->addText('TIPE: PGK');
        $section->addText('S:2) Ini contoh soal Pilihan Ganda Kompleks (Jawaban benar lebih dari satu).');
        $section->addText('A:) Pilihan A');
        $section->addText('B:) Pilihan B');
        $section->addText('C:) Pilihan C');
        $section->addText('D:) Pilihan D');
        $section->addText('JAWAB: A, C');
        $section->addTextBreak(1);

        $section->addText('TIPE: LS');
        $section->addText('S:3) Ini contoh soal Listening (file audio dapat diunggah melalui tombol Edit Soal setelah import).');
        $section->addText('A:) Pilihan A');
        $section->addText('B:) Pilihan B');
        $section->addText('C:) Pilihan C');
        $section->addText('D:) Pilihan D');
        $section->addText('JAWAB: A');
        $section->addTextBreak(1);

        $section->addText('TIPE: MJ');
        $section->addText('S:4) Ini contoh soal Menjodohkan.');
        $section->addText('KIRI:) Indonesia');
        $section->addText('KANAN:) Jakarta');
        $section->addText('KIRI:) Malaysia');
        $section->addText('KANAN:) Kuala Lumpur');
        $section->addTextBreak(1);

        $section->addText('TIPE: IS');
        $section->addText('S:5) Ini contoh soal Isian Singkat.');
        $section->addText('JAWAB: KataKunci');
        $section->addTextBreak(1);

        $section->addText('TIPE: UR');
        $section->addText('S:6) Ini contoh soal Uraian / Essay.');
        $section->addText('JAWAB: Referensi cara menjawab untuk guru (opsional)');
        $section->addTextBreak(1);

        $section->addText('TIPE: MT');
        $section->addText('S:7) Ini contoh soal Mengurutkan. Tulis dari urutan pertama ke terakhir.');
        $section->addText('ITEM:) Pertama');
        $section->addText('ITEM:) Kedua');
        $section->addText('ITEM:) Ketiga');
        $section->addTextBreak(1);

        $section->addText('TIPE: BS');
        $section->addText('S:8) Ini contoh soal Benar / Salah. JAWAB diisi BENAR atau SALAH.');
        $section->addText('JAWAB: BENAR');
        $section->addTextBreak(1);

        $section->addText('TIPE: ST');
        $section->addText('S:9) Ini contoh soal Setuju / Tidak. JAWAB diisi SETUJU atau TIDAK SETUJU.');
        $section->addText('JAWAB: TIDAK SETUJU');
        $section->addTextBreak(1);

        $objWriter = IOFactory::createWriter($phpWord, 'Word2007');
        $tempFile = tempnam(sys_get_temp_dir(), 'template_soal_');
        $objWriter->save($tempFile);

        return response()->download($tempFile, 'template_impor_soal.docx')->deleteFileAfterSend(true);
    }

    public function exportWord(string $id)
    {
        $bankSoal = BankSoal::with(['subject', 'guru', 'questions'])->findOrFail($id);

        if ($bankSoal->questions->isEmpty()) {
            return back()->with('error', 'Bank soal ini belum memiliki butir soal untuk diunduh.');
        }

        $exporter = new \App\Services\BankSoalWordExporter();
        $result = $exporter->generate($bankSoal);

        return response()->download($result['path'], $result['filename'])->deleteFileAfterSend(true);
    }

    public function destroy(string $id)
    {
        $bankSoal = BankSoal::findOrFail($id);
        $bankSoal->delete();

        return redirect()->route('admin.bank-soal.index')->with('success', 'Bank Soal berhasil dihapus.');
    }
}
