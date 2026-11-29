@extends('layouts.admin')

@section('title', 'Tambah User')

@section('content')
<div class="mb-3">
    <a href="{{ route('admin.user.index') }}" class="btn btn-secondary btn-sm"><i class="align-middle" data-feather="arrow-left"></i> Kembali</a>
</div>
<h1 class="h3 mb-3">Tambah Data User</h1>
<div class="card shadow-sm border-0">
    <div class="card-body">
        <form action="{{ route('admin.user.store') }}" method="POST">
            @csrf
            <div class="mb-3">
                <label class="form-label fw-bold">Jenis / Role User</label>
                <select name="role" id="role-select" class="form-select @error('role') is-invalid @enderror" required>
                    <option value="admin" {{ old('role', 'admin') === 'admin' ? 'selected' : '' }}>Admin (Akses Penuh)</option>
                    <option value="pengawas" {{ old('role') === 'pengawas' ? 'selected' : '' }}>Pengawas Ujian</option>
                </select>
                @error('role') <div class="invalid-feedback">{{ $message }}</div> @enderror
                <div id="pengawas-note" class="alert alert-info py-2 px-3 small mt-2 mb-0 d-none border-0">
                    Akun <strong>Pengawas</strong> login melalui halaman <code>/pengawas/login</code> dan <strong>tidak dapat mengubah passwordnya sendiri</strong>.
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label">Nama Lengkap</label>
                <input type="text" class="form-control @error('name') is-invalid @enderror" name="name" value="{{ old('name') }}" required>
                @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="mb-3">
                <label class="form-label">Username</label>
                <input type="text" class="form-control @error('username') is-invalid @enderror" name="username" value="{{ old('username') }}" required>
                @error('username') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="mb-3" id="email-field-group">
                <label class="form-label">Email</label>
                <input type="email" id="email-input" class="form-control @error('email') is-invalid @enderror" name="email" value="{{ old('email') }}" required>
                @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="mb-3">
                <label class="form-label">Password <small class="text-muted">(Minimal 6 karakter)</small></label>
                <input type="password" class="form-control @error('password') is-invalid @enderror" name="password" required>
                @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <button type="submit" class="btn btn-primary px-4">Simpan</button>
        </form>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const roleSelect = document.getElementById('role-select');
    const emailGroup = document.getElementById('email-field-group');
    const emailInput = document.getElementById('email-input');
    const pengawasNote = document.getElementById('pengawas-note');

    function toggleRoleFields() {
        const isPengawas = roleSelect.value === 'pengawas';
        if (isPengawas) {
            emailGroup.classList.add('d-none');
            emailInput.removeAttribute('required');
            pengawasNote.classList.remove('d-none');
        } else {
            emailGroup.classList.remove('d-none');
            emailInput.setAttribute('required', 'required');
            pengawasNote.classList.add('d-none');
        }
    }

    roleSelect.addEventListener('change', toggleRoleFields);
    toggleRoleFields();
});
</script>
@endpush
@endsection
