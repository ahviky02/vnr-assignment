<?php

namespace App\Http\Controllers;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class Profile extends Controller
{
    public function index()
    {
        return view('profile');
    }

    public function store(Request $request)
    {
        try {
        $date = $request->validate([
            'profile_picture' => 'required|image',
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:10',
            'password' => 'required|string|min:6',
        ]);


        if($request->hasFile('profile_picture')) {
            $date['profile_picture'] = $request->file('profile_picture')->store('profile_pictures', 'public');
        }
        User::create([
            'profile_picture' => $date['profile_picture'],
            'name' => $date['name'],
            'email' => $date['email'],
            'phone' => $date['phone'],
            'password' => Hash::make($date['password'])
        ]);

        return redirect()->back()->with('success', 'Profile created successfully!');
        } catch (\Exception $e) {
            dd($e);
            return redirect()->back()->with('error', 'An error occurred while creating the profile: ' . $e->getMessage());
        }
    }

    public function edit($id)
    {
        $user = User::findOrFail($id);
        return view('edit', compact('user'));
    }

    public function update(Request $request, $id)
    {
        try {
            $date = $request->validate([
                'profile_picture' => 'nullable|image',
                'name' => 'required|string|max:255',
                'email' => 'required|email|max:255',
                'phone' => 'nullable|string|max:10',
                'password' => 'nullable|string|min:6',
            ]);

            $user = User::findOrFail($id);

            if($request->hasFile('profile_picture')) {
                $date['profile_picture'] = $request->file('profile_picture')->store('profile_pictures', 'public');
            }

            $user->update([
                'profile_picture' => $date['profile_picture'] ?? $user->profile_picture,
                'name' => $date['name'],
                'email' => $date['email'],
                'phone' => $date['phone'],
                'password' => isset($date['password']) ? Hash::make($date['password']) : $user->password
            ]);

            return redirect()->back()->with('success', 'Profile updated successfully!');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'An error occurred while updating the profile: ' . $e->getMessage());
        }
    }   

    public function show($id)
    {
        $user = User::findOrFail($id);
        return view('profile_show', compact('user'));
    }
}
