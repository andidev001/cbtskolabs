<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function index()
    {
        $settings = [
            'nama_instansi' => Setting::get('nama_instansi'),
            'alamat' => Setting::get('alamat'),
            'telepon' => Setting::get('telepon'),
            'email' => Setting::get('email'),
            'kepala_sekolah' => Setting::get('kepala_sekolah'),
            'nip_kepala_sekolah' => Setting::get('nip_kepala_sekolah'),
            'jenjang' => Setting::get('jenjang'),
            'status' => Setting::get('status'),
            'logo' => Setting::get('logo'),
            'kop_surat' => Setting::get('kop_surat'),
        ];
        return view('admin.settings.index', compact('settings'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nama_instansi' => 'required|string|max:255',
            'alamat' => 'nullable|string',
            'telepon' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'kepala_sekolah' => 'nullable|string|max:255',
            'nip_kepala_sekolah' => 'nullable|string|max:255',
            'jenjang' => 'nullable|string|max:50',
            'status' => 'nullable|string|max:50',
            'logo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'kop_surat' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        foreach ($data as $key => $value) {
            if ($key == 'logo' && $request->hasFile('logo')) {
                $targetDir = public_path('uploads');
                if (!file_exists($targetDir)) {
                    @mkdir($targetDir, 0775, true);
                }
                $file = $request->file('logo');
                $filename = 'logo_' . time() . '.' . $file->getClientOriginalExtension();
                $file->move($targetDir, $filename);
                Setting::set('logo', 'uploads/' . $filename);
                continue;
            }
            if ($key == 'kop_surat' && $request->hasFile('kop_surat')) {
                $targetDir = public_path('uploads');
                if (!file_exists($targetDir)) {
                    @mkdir($targetDir, 0775, true);
                }
                $file = $request->file('kop_surat');
                $filename = 'kop_surat_' . time() . '.' . $file->getClientOriginalExtension();
                $file->move($targetDir, $filename);
                Setting::set('kop_surat', 'uploads/' . $filename);
                continue;
            }
            Setting::set($key, $value);
        }

        return back()->with('success', 'Informasi instansi berhasil diperbarui.');
    }
    public function backup()
    {
        try {
            $connection = \Illuminate\Support\Facades\DB::connection();
            $pdo = $connection->getPdo();
            $database = $connection->getDatabaseName();

            // Pastikan koneksi & daftar tabel valid sebelum memulai streaming
            $tablesStmt = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
            $tables = $tablesStmt->fetchAll(\PDO::FETCH_COLUMN);
            $tablesStmt->closeCursor();

            $date = date('Y-m-d_H-i-s');
            $filename = "backup_{$database}_{$date}.sql";

            return response()->streamDownload(function () use ($pdo, $database, $tables) {
                @set_time_limit(0);
                @ini_set('max_execution_time', '0');
                @ini_set('memory_limit', '512M');

                $flushOutput = static function (): void {
                    if (ob_get_level() > 0) {
                        @ob_flush();
                    }
                    @flush();
                };

                echo "-- Database Backup: {$database}\n";
                echo "-- Generated at: " . date('Y-m-d H:i:s') . "\n\n";
                echo "SET FOREIGN_KEY_CHECKS=0;\n";
                echo "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n\n";
                $flushOutput();

                $prevBuffered = $pdo->getAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);

                try {
                    foreach ($tables as $table) {
                        echo "-- --------------------------------------------------------\n";
                        echo "-- Struktur dari tabel `{$table}`\n";
                        echo "-- --------------------------------------------------------\n\n";
                        echo "DROP TABLE IF EXISTS `{$table}`;\n";

                        $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
                        $createStmt = $pdo->query("SHOW CREATE TABLE `{$table}`");
                        $createRow = $createStmt->fetch(\PDO::FETCH_NUM);
                        $createStmt->closeCursor();
                        if (!empty($createRow[1])) {
                            echo $createRow[1] . ";\n\n";
                        }

                        // Gunakan unbuffered query agar tabel besar tidak dimuat sekaligus ke RAM
                        $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
                        $rowsStmt = $pdo->query("SELECT * FROM `{$table}`");

                        $colList = null;
                        $valuesList = [];
                        $batchCount = 0;
                        $batchBytes = 0;
                        $hasRows = false;

                        while ($row = $rowsStmt->fetch(\PDO::FETCH_ASSOC)) {
                            $hasRows = true;
                            if ($colList === null) {
                                $columns = array_map(fn($col) => "`{$col}`", array_keys($row));
                                $colList = implode(', ', $columns);
                            }

                            $vals = [];
                            foreach ($row as $val) {
                                $vals[] = is_null($val) ? 'NULL' : $pdo->quote((string) $val);
                            }

                            $tuple = '(' . implode(', ', $vals) . ')';
                            $valuesList[] = $tuple;
                            $batchCount++;
                            $batchBytes += strlen($tuple);

                            // Flush setiap 50 baris atau >= 512KB agar hemat RAM & aman dari max_allowed_packet
                            if ($batchCount >= 50 || $batchBytes >= 524288) {
                                echo "INSERT INTO `{$table}` ({$colList}) VALUES\n" . implode(",\n", $valuesList) . ";\n";
                                $flushOutput();
                                $valuesList = [];
                                $batchCount = 0;
                                $batchBytes = 0;
                            }
                        }
                        $rowsStmt->closeCursor();

                        if (!empty($valuesList)) {
                            echo "INSERT INTO `{$table}` ({$colList}) VALUES\n" . implode(",\n", $valuesList) . ";\n";
                        }
                        if ($hasRows) {
                            echo "\n";
                        }
                        $flushOutput();
                    }
                } finally {
                    $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, (bool) $prevBuffered);
                }

                echo "SET FOREIGN_KEY_CHECKS=1;\n";
                $flushOutput();
            }, $filename, [
                'Content-Type' => 'application/sql; charset=UTF-8',
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
                'Pragma' => 'no-cache',
                'X-Accel-Buffering' => 'no',
            ]);
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal membuat backup database: ' . $e->getMessage());
        }
    }

    public function restore(\Illuminate\Http\Request $request)
    {
        $request->validate([
            'backup_file' => 'required|file'
        ]);

        try {
            $file = $request->file('backup_file');

            if (strtolower($file->getClientOriginalExtension()) !== 'sql') {
                return back()->with('error', 'File harus berformat .sql');
            }

            @set_time_limit(0);
            @ini_set('max_execution_time', '0');
            @ini_set('memory_limit', '512M');

            $pdo = \Illuminate\Support\Facades\DB::connection()->getPdo();
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0');

            try {
                $this->executeSqlFile($file->getRealPath(), $pdo);
            } finally {
                $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
            }

            return back()->with('success', 'Database berhasil di-restore.');
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal me-restore database: ' . $e->getMessage());
        }
    }

    /**
     * Eksekusi file .sql secara bertahap (streaming) per statement agar hemat memori.
     */
    private function executeSqlFile(string $filePath, \PDO $pdo): void
    {
        $handle = fopen($filePath, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('Tidak dapat membuka file backup.');
        }

        $statement = '';
        $carry = '';
        $inSingleQuote = false;
        $inDoubleQuote = false;
        $inBacktick = false;
        $inLineComment = false;
        $inBlockComment = false;
        $escaped = false;

        $flushStatement = static function (string &$stmt) use ($pdo): void {
            $trimmed = trim($stmt);
            $stmt = '';
            if ($trimmed !== '') {
                $pdo->exec($trimmed);
            }
        };

        try {
            while (!feof($handle) || $carry !== '') {
                $read = feof($handle) ? '' : fread($handle, 65536);
                if ($read === false) {
                    throw new \RuntimeException('Gagal membaca file backup.');
                }

                $buf = $carry . $read;
                $carry = '';
                $isEof = feof($handle);

                $len = strlen($buf);
                for ($i = 0; $i < $len; $i++) {
                    // Sisakan 3 byte terakhir untuk diproses bersama chunk berikutnya agar lookahead selalu aman
                    if (!$isEof && ($len - $i) <= 3) {
                        $carry = substr($buf, $i) . $carry;
                        break;
                    }

                    $ch = $buf[$i];
                    $next = ($i + 1 < $len) ? $buf[$i + 1] : '';
                    $afterNext = ($i + 2 < $len) ? $buf[$i + 2] : '';

                    if ($inLineComment) {
                        if ($ch === "\n") {
                            $inLineComment = false;
                        }
                        continue;
                    }

                    if ($inBlockComment) {
                        if ($ch === '*' && $next === '/') {
                            $inBlockComment = false;
                            $i++;
                        }
                        continue;
                    }

                    if ($inSingleQuote) {
                        $statement .= $ch;
                        if ($escaped) {
                            $escaped = false;
                        } elseif ($ch === '\\') {
                            $escaped = true;
                        } elseif ($ch === "'") {
                            if ($next === "'") {
                                $statement .= "'";
                                $i++;
                            } else {
                                $inSingleQuote = false;
                            }
                        }
                        continue;
                    }

                    if ($inDoubleQuote) {
                        $statement .= $ch;
                        if ($escaped) {
                            $escaped = false;
                        } elseif ($ch === '\\') {
                            $escaped = true;
                        } elseif ($ch === '"') {
                            if ($next === '"') {
                                $statement .= '"';
                                $i++;
                            } else {
                                $inDoubleQuote = false;
                            }
                        }
                        continue;
                    }

                    if ($inBacktick) {
                        $statement .= $ch;
                        if ($ch === '`') {
                            if ($next === '`') {
                                $statement .= '`';
                                $i++;
                            } else {
                                $inBacktick = false;
                            }
                        }
                        continue;
                    }

                    // Outside quotes/comments
                    if ($ch === '#' || ($ch === '-' && $next === '-' && ($afterNext === ' ' || $afterNext === "\t" || $afterNext === "\r" || $afterNext === "\n" || $afterNext === ''))) {
                        $inLineComment = true;
                        continue;
                    }

                    if ($ch === '/' && $next === '*' && $afterNext !== '!') {
                        $inBlockComment = true;
                        $i++;
                        continue;
                    }

                    if ($ch === "'") {
                        $inSingleQuote = true;
                        $statement .= $ch;
                        continue;
                    }

                    if ($ch === '"') {
                        $inDoubleQuote = true;
                        $statement .= $ch;
                        continue;
                    }

                    if ($ch === '`') {
                        $inBacktick = true;
                        $statement .= $ch;
                        continue;
                    }

                    if ($ch === ';') {
                        $flushStatement($statement);
                        continue;
                    }

                    $statement .= $ch;
                }
            }

            $flushStatement($statement);
        } finally {
            fclose($handle);
        }
    }
}

