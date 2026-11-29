@extends('layouts.pengawas')

@section('title', 'Edit Profil')

@section('content')
<h1 class="h3 mb-3">Pengaturan Profil</h1>

<div class="row">
    <div class="col-md-4 col-xl-3">
        <div class="card mb-3">
            <div class="card-header">
                <h5 class="card-title mb-0">Foto Profil</h5>
            </div>
            <div class="card-body text-center">
                @if(auth('pengawas')->user()->photo)
                    <img src="{{ asset(auth('pengawas')->user()->photo) }}" alt="" class="img-fluid rounded-circle mb-2" width="128" height="128" style="object-fit: cover;" onerror="this.onerror=null; this.outerHTML='<div class=\'d-inline-flex align-items-center justify-content-center text-white rounded-circle shadow-sm mb-2\' style=\'width:128px;height:128px; font-weight:bold; font-size:3rem; background: linear-gradient(135deg, #4361ee, #3a0ca3);\'>{{ strtoupper(substr(auth('pengawas')->user()->name, 0, 1)) }}</div>';" />
                @else
                    <img src="{{ asset('assets/adminkit/img/avatars/avatar.jpg') }}" alt="Default Avatar" class="img-fluid rounded-circle mb-2" width="128" height="128" />
                @endif
                <h5 class="card-title mb-0">{{ auth('pengawas')->user()->name }}</h5>
                <div class="text-muted mb-2">Pengawas Ujian</div>
            </div>
        </div>
    </div>

    <div class="col-md-8 col-xl-9">
        <div class="card">
            <div class="card-header">
                <h5 class="card-title mb-0">Informasi Pribadi</h5>
            </div>
            <div class="card-body">
                <form action="{{ route('pengawas.profile.update') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Nama Lengkap</label>
                            <input type="text" class="form-control @error('name') is-invalid @enderror" name="name" value="{{ old('name', $user->name) }}" required>
                            @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Username</label>
                            <input type="text" class="form-control @error('username') is-invalid @enderror" name="username" value="{{ old('username', $user->username) }}" required>
                            @error('username') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-12 mb-3">
                            <label class="form-label">Ganti Foto Profil</label>
                            <input type="file" class="form-control @error('photo') is-invalid @enderror" name="photo">
                            @error('photo') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            <small class="text-muted">Format: JPG, PNG, GIF. Max: 2MB</small>
                        </div>
                    </div>

                    <hr>
                    <div class="alert alert-warning border-0 py-2 px-3 small mb-0" style="background-color: #fff8e1; color: #856404;">
                        <i class="align-middle me-1" data-feather="lock" style="width: 14px; height: 14px;"></i>
                        <strong>Keamanan Akun:</strong> Akun Pengawas tidak diperbolehkan mengubah password secara mandiri. Hubungi Administrator apabila membutuhkan reset password.
                    </div>

                    <div class="text-end mt-4">
                        <button type="submit" class="btn btn-primary px-4">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

