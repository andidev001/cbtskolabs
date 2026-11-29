@extends('layouts.admin')

@section('title', 'Edit User ' . ucfirst($role ?? 'admin'))

@section('content')
<div class="mb-3">
    <a href="{{ route('admin.user.index') }}" class="btn btn-secondary btn-sm"><i class="align-middle" data-feather="arrow-left"></i> Kembali</a>
</div>
<div class="d-flex align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Edit Data User</h1>
    <span class="badge bg-{{ ($role ?? 'admin') === 'pengawas' ? 'success' : 'primary' }}">{{ ($role ?? 'admin') === 'pengawas' ? 'Pengawas' : 'Admin' }}</span>
</div>
<div class="card shadow-sm border-0">
    <div class="card-body">
        <form action="{{ route('admin.user.update', $user->id) }}" method="POST">
            @csrf
            @method('PUT')
            <input type="hidden" name="role" value="{{ $role ?? 'admin' }}">
            <div class="mb-3">
                <label class="form-label">Nama Lengkap</label>
                <input type="text" class="form-control @error('name') is-invalid @enderror" name="name" value="{{ old('name', $user->name) }}" required>
                @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="mb-3">
                <label class="form-label">Username</label>
                <input type="text" class="form-control @error('username') is-invalid @enderror" name="username" value="{{ old('username', $user->username) }}" required>
                @error('username') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            @if(($role ?? 'admin') === 'admin')
            <div class="mb-3">
                <label class="form-label">Email</label>
                <input type="email" class="form-control @error('email') is-invalid @enderror" name="email" value="{{ old('email', $user->email) }}" required>
                @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            @endif
            <div class="mb-3">
                <label class="form-label">Password <small class="text-muted">(Kosongkan jika tidak ganti)</small></label>
                <input type="password" class="form-control @error('password') is-invalid @enderror" name="password">
                @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <button type="submit" class="btn btn-primary px-4">Update</button>
        </form>
    </div>
</div>
@endsection
