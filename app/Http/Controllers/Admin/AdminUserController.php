<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Pengawas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AdminUserController extends Controller
{
    public function index(Request $request)
    {
        if ($request->ajax()) {
            $admins = Admin::select('id', 'name', 'username', 'email', 'created_at')
                ->get()
                ->map(function ($item) {
                    return [
                        'id' => $item->id,
                        'name' => $item->name,
                        'username' => $item->username,
                        'email' => $item->email ?: '-',
                        'role' => 'admin',
                        'role_label' => '<span class="badge bg-primary">Admin</span>',
                        'sort_time' => $item->created_at ? $item->created_at->timestamp : 0,
                    ];
                });

            $pengawas = Pengawas::select('id', 'name', 'username', 'created_at')
                ->get()
                ->map(function ($item) {
                    return [
                        'id' => $item->id,
                        'name' => $item->name,
                        'username' => $item->username,
                        'email' => '-',
                        'role' => 'pengawas',
                        'role_label' => '<span class="badge bg-success">Pengawas</span>',
                        'sort_time' => $item->created_at ? $item->created_at->timestamp : 0,
                    ];
                });

            $data = $admins->concat($pengawas)->sortByDesc('sort_time')->values();

            return \Yajra\DataTables\Facades\DataTables::of($data)
                ->addIndexColumn()
                ->addColumn('action', function ($row) {
                    $deleteUrl = route('admin.user.destroy', $row['id']) . '?role=' . $row['role'];
                    $updateUrl = route('admin.user.update', $row['id']);

                    $btn = '<div class="text-center text-nowrap">';
                    $btn .= '<button type="button" class="btn btn-sm btn-primary me-1 btn-edit-user" title="Edit" data-bs-toggle="tooltip" '
                        . 'data-id="' . $row['id'] . '" '
                        . 'data-role="' . $row['role'] . '" '
                        . 'data-name="' . htmlspecialchars($row['name'], ENT_QUOTES) . '" '
                        . 'data-username="' . htmlspecialchars($row['username'], ENT_QUOTES) . '" '
                        . 'data-email="' . htmlspecialchars($row['email'] === '-' ? '' : $row['email'], ENT_QUOTES) . '" '
                        . 'data-url="' . $updateUrl . '">'
                        . '<i class="align-middle" data-feather="edit-2"></i></button>';
                    $btn .= '<form action="' . $deleteUrl . '" method="POST" class="d-inline">'
                        . csrf_field()
                        . method_field('DELETE')
                        . '<button type="submit" class="btn btn-sm btn-danger btn-delete" title="Hapus"><i class="align-middle" data-feather="trash-2"></i></button>'
                        . '</form>';
                    $btn .= '</div>';
                    return $btn;
                })
                ->rawColumns(['role_label', 'action'])
                ->make(true);
        }
        return view('admin.user.index');
    }

    public function create()
    {
        return view('admin.user.create');
    }

    public function store(Request $request)
    {
        $role = $request->input('role', 'admin');

        if (!in_array($role, ['admin', 'pengawas'], true)) {
            return back()->withInput()->with('error', 'Role user tidak valid.');
        }

        if ($role === 'pengawas') {
            $request->validate([
                'name' => 'required|string|max:255',
                'username' => 'required|string|max:50|unique:pengawas,username',
                'password' => 'required|min:6',
            ]);

            Pengawas::create([
                'name' => $request->name,
                'username' => $request->username,
                'password' => Hash::make($request->password),
            ]);

            return redirect()->route('admin.user.index')->with('success', 'User Pengawas berhasil ditambahkan.');
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'username' => 'required|string|max:50|unique:admins,username',
            'email' => 'required|email|unique:admins,email',
            'password' => 'required|min:6',
        ]);

        Admin::create([
            'name' => $request->name,
            'username' => $request->username,
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ]);

        return redirect()->route('admin.user.index')->with('success', 'User Admin berhasil ditambahkan.');
    }

    public function edit(Request $request, $id)
    {
        $role = $request->query('role', 'admin');
        if ($role === 'pengawas') {
            $user = Pengawas::findOrFail($id);
        } else {
            $role = 'admin';
            $user = Admin::findOrFail($id);
        }

        return view('admin.user.edit', compact('user', 'role'));
    }

    public function update(Request $request, $id)
    {
        $role = $request->input('role', $request->query('role', 'admin'));

        if ($role === 'pengawas') {
            $user = Pengawas::findOrFail($id);
            $request->validate([
                'name' => 'required|string|max:255',
                'username' => 'required|string|max:50|unique:pengawas,username,' . $user->id,
                'password' => 'nullable|min:6',
            ]);

            $data = [
                'name' => $request->name,
                'username' => $request->username,
            ];

            if ($request->filled('password')) {
                $data['password'] = Hash::make($request->password);
            }

            $user->update($data);

            return redirect()->route('admin.user.index')->with('success', 'User Pengawas berhasil diperbarui.');
        }

        $user = Admin::findOrFail($id);
        $request->validate([
            'name' => 'required|string|max:255',
            'username' => 'required|string|max:50|unique:admins,username,' . $user->id,
            'email' => 'required|email|unique:admins,email,' . $user->id,
            'password' => 'nullable|min:6',
        ]);

        $data = [
            'name' => $request->name,
            'username' => $request->username,
            'email' => $request->email,
        ];

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $user->update($data);

        return redirect()->route('admin.user.index')->with('success', 'User Admin berhasil diperbarui.');
    }

    public function destroy(Request $request, $id)
    {
        $role = $request->query('role', $request->input('role', 'admin'));

        if ($role === 'pengawas') {
            $user = Pengawas::findOrFail($id);
            $user->delete();
            return redirect()->route('admin.user.index')->with('success', 'User Pengawas berhasil dihapus.');
        }

        if (Admin::count() <= 1) {
            return back()->with('error', 'Tidak bisa menghapus user admin terakhir.');
        }

        $user = Admin::findOrFail($id);
        if (auth('admin')->id() === $user->id) {
            return back()->with('error', 'Tidak bisa menghapus akun admin yang sedang digunakan.');
        }

        $user->delete();
        return redirect()->route('admin.user.index')->with('success', 'User Admin berhasil dihapus.');
    }
}
