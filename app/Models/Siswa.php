<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class Siswa extends Authenticatable
{
    use HasApiTokens, Notifiable;

    protected $fillable = [
        'nomer_ujian',
        'name',
        'username',
        'nisn',
        'religion_id',
        'jurusan_id',
        'group_id',
        'sesi',
        'status',
        'password',
        'password_raw',
        'is_logged_in',
        'session_id',
    ];

    public function religion()
    {
        return $this->belongsTo(Religion::class);
    }

    public function jurusan()
    {
        return $this->belongsTo(Jurusan::class);
    }

    public function group()
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * Ambil hasil ujian siswa yang masih berlangsung (belum selesai & jadwal masih aktif).
     */
    public function activeOngoingExamResult(): ?ExamResult
    {
        return ExamResult::with('examSchedule:id,name,end_at,is_active')
            ->where('siswa_id', $this->id)
            ->where('status', 'ongoing')
            ->whereNull('finished_at')
            ->whereHas('examSchedule', function ($q) {
                $q->where('is_active', true)
                  ->where('end_at', '>=', now());
            })
            ->latest('started_at')
            ->first();
    }

    protected $hidden = [
        'password',
        'remember_token',
    ];
}
