@extends('layouts.admin')

@section('title', 'Data User')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0">Data User <small class="text-muted fs-6">(Admin & Pengawas)</small></h1>
    <button type="button" class="btn btn-primary" style="background-color: #3b31c1; border: none;" data-bs-toggle="modal" data-bs-target="#createUserModal">
        <i class="align-middle" data-feather="plus"></i> Tambah User
    </button>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="table-responsive">
            <table class="table table-hover mb-0 w-100" id="user-table">
                <thead class="bg-light">
                    <tr>
                        <th width="50" class="text-center">No</th>
                        <th>Nama</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th class="text-center" width="120">Role</th>
                        <th class="text-center" width="150">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Tambah User -->
<div class="modal fade" id="createUserModal" tabindex="-1" aria-labelledby="createUserModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="createUserModalLabel">Tambah Data User</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="{{ route('admin.user.store') }}" method="POST">
                @csrf
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Jenis / Role User</label>
                        <select name="role" id="modal-role-select" class="form-select" required>
                            <option value="admin" {{ old('role', 'admin') === 'admin' ? 'selected' : '' }}>Admin (Akses Penuh)</option>
                            <option value="pengawas" {{ old('role') === 'pengawas' ? 'selected' : '' }}>Pengawas Ujian</option>
                        </select>
                        <div id="modal-pengawas-note" class="alert alert-info py-2 px-3 small mt-2 mb-0 d-none border-0" style="background-color: #eef5ff; color: #1967d2;">
                            Akun <strong>Pengawas</strong> login melalui halaman <code>/pengawas/login</code> dan <strong>tidak dapat mengubah passwordnya sendiri</strong>.
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Nama Lengkap</label>
                        <input type="text" class="form-control" name="name" value="{{ old('name') }}" placeholder="Masukkan nama lengkap" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Username</label>
                        <input type="text" class="form-control" name="username" value="{{ old('username') }}" placeholder="Masukkan username login" required>
                    </div>
                    <div class="mb-3" id="modal-email-group">
                        <label class="form-label small fw-bold text-muted">Email</label>
                        <input type="email" id="modal-email-input" class="form-control" name="email" value="{{ old('email') }}" placeholder="Masukkan email admin" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold text-muted">Password <span class="fw-normal">(Minimal 6 karakter)</span></label>
                        <input type="password" class="form-control" name="password" placeholder="Minimal 6 karakter" required>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4" style="background-color: #3b31c1; border: none;">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Edit User -->
<div class="modal fade" id="editUserModal" tabindex="-1" aria-labelledby="editUserModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="editUserModalLabel">
                    Edit Data User <span id="edit-role-badge" class="badge bg-light text-dark ms-1">Admin</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="editUserForm" method="POST" action="">
                @csrf
                @method('PUT')
                <input type="hidden" name="role" id="edit_user_role" value="admin">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Nama Lengkap</label>
                        <input type="text" class="form-control" name="name" id="edit_user_name" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted">Username</label>
                        <input type="text" class="form-control" name="username" id="edit_user_username" required>
                    </div>
                    <div class="mb-3" id="edit-email-group">
                        <label class="form-label small fw-bold text-muted">Email</label>
                        <input type="email" class="form-control" name="email" id="edit_user_email" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold text-muted">Password Baru <span class="fw-normal">(Kosongkan jika tidak ganti)</span></label>
                        <input type="password" class="form-control" name="password" id="edit_user_password" placeholder="Kosongkan jika tetap">
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4" style="background-color: #3b31c1; border: none;">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
$(function() {
    document.body.appendChild(document.getElementById('createUserModal'));
    document.body.appendChild(document.getElementById('editUserModal'));

    function toggleCreateRoleFields() {
        var isPengawas = $('#modal-role-select').val() === 'pengawas';
        if (isPengawas) {
            $('#modal-email-group').addClass('d-none');
            $('#modal-email-input').prop('required', false);
            $('#modal-pengawas-note').removeClass('d-none');
        } else {
            $('#modal-email-group').removeClass('d-none');
            $('#modal-email-input').prop('required', true);
            $('#modal-pengawas-note').addClass('d-none');
        }
    }

    $('#modal-role-select').on('change', toggleCreateRoleFields);
    toggleCreateRoleFields();

    $(document).on('click', '.btn-edit-user', function() {
        var role = $(this).data('role') || 'admin';
        var name = $(this).data('name');
        var username = $(this).data('username');
        var email = $(this).data('email');
        var url = $(this).data('url');

        $('#editUserForm').attr('action', url);
        $('#edit_user_role').val(role);
        $('#edit_user_name').val(name);
        $('#edit_user_username').val(username);
        $('#edit_user_password').val('');

        if (role === 'pengawas') {
            $('#edit-role-badge').text('Pengawas').removeClass('bg-light text-dark').addClass('bg-success text-white');
            $('#edit-email-group').addClass('d-none');
            $('#edit_user_email').prop('required', false).val('');
        } else {
            $('#edit-role-badge').text('Admin').removeClass('bg-success text-white').addClass('bg-light text-dark');
            $('#edit-email-group').removeClass('d-none');
            $('#edit_user_email').prop('required', true).val(email);
        }

        var editModal = new bootstrap.Modal(document.getElementById('editUserModal'));
        editModal.show();
    });

    $('#user-table').DataTable({
        processing: true,
        serverSide: true,
        ajax: "{{ route('admin.user.index') }}",
        columns: [
            {data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false, className: 'text-center'},
            {data: 'name', name: 'name', className: 'fw-semibold'},
            {data: 'username', name: 'username'},
            {data: 'email', name: 'email'},
            {data: 'role_label', name: 'role', orderable: false, searchable: false, className: 'text-center'},
            {data: 'action', name: 'action', orderable: false, searchable: false}
        ],
        language: {
            url: '//cdn.datatables.net/plug-ins/1.13.7/i18n/id.json'
        },
        drawCallback: function() {
            feather.replace();
        }
    });
});
</script>
@endpush
@endsection
