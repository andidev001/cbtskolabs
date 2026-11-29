<?php

namespace App\Http\Controllers\Pengawas;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function edit()
    {
        $user = auth('pengawas')->user();
        return view('pengawas.profile.edit', compact('user'));
    }

    public function update(Request $request)
    {
        $user = auth('pengawas')->user();

        $request->validate([
            'name' => 'required|string|max:255',
            'username' => 'required|string|max:50|unique:pengawas,username,' . $user->id,
            'photo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        // Khusus akun Pengawas tidak diperbolehkan mengubah password secara mandiri
        $data = [
            'name' => $request->name,
            'username' => $request->username,
        ];

        if ($request->hasFile('photo')) {
            // Delete old photo if exists
            if ($user->photo && file_exists(public_path($user->photo))) {
                unlink(public_path($user->photo));
            }

            $file = $request->file('photo');
            $filename = 'pengawas_' . $user->id . '_' . time() . '.' . $file->getClientOriginalExtension();
            $targetDir = public_path('uploads/profile');
            if (!file_exists($targetDir)) {
                @mkdir($targetDir, 0775, true);
            }
            $file->move($targetDir, $filename);
            $data['photo'] = 'uploads/profile/' . $filename;
        }

        $user->update($data);

        return back()->with('success', 'Profil berhasil diperbarui.');
    }
}

