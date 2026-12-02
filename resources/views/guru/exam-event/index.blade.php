@extends('layouts.guru')

@section('title', 'Manage event ujian')

@section('content')
<div class="mb-3">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">Home</a></li>
            <li class="breadcrumb-item active" aria-current="page">Manage event ujian</li>
        </ol>
    </nav>
</div>

{{-- Tombol tambah event ujian disembunyikan (hanya Admin yang dapat menambah event) --}}

<div class="card shadow-sm border-0">
    <div class="card-body pt-4">
        <h4 class="mb-1"><strong>Manage event ujian</strong></h4>
        <p class="text-muted small mb-4">Daftar event ujian</p>

        <div class="table-responsive">
            <table class="table table-bordered table-hover mb-0 w-100" id="event-table">
                <thead class="bg-light">
                    <tr>
                        <th width="50" class="fw-bold text-center">No</th>
                        <th class="fw-bold">Nama event</th>
                        <th class="fw-bold">Status</th>
                        <th width="250" class="fw-bold text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- Modal Tambah & Edit Event disembunyikan (hanya Admin yang dapat mengelola event) --}}

@push('scripts')
<script>
$(function() {
    $('#event-table').DataTable({
        processing: true,
        serverSide: true,
        ajax: "{{ route('guru.exam-event.index') }}",
        columns: [
            {data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false, className: 'text-center'},
            {data: 'name', name: 'name', className: 'fw-bold'},
            {data: 'status_label', name: 'is_active', className: 'text-center'},
            {data: 'action', name: 'action', orderable: false, searchable: false}
        ],
        language: {
            url: '//cdn.datatables.net/plug-ins/1.13.7/i18n/id.json'
        },
        drawCallback: function() {
            feather.replace();
            $('[data-bs-toggle="tooltip"]').tooltip();
        }
    });
});
</script>
@endpush

<style>
    .breadcrumb-item a { color: #3b31c1; text-decoration: none; }
    .table thead th { border-top: none; }
    .pagination .page-link { color: #3b31c1; cursor: pointer; }
    .pagination .page-item.active .page-link { color: #fff; }
    .btn-outline-success:hover { background-color: #28a745; color: #fff !important; }
</style>
@endsection
