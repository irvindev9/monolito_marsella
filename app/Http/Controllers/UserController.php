<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;

class UserController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
       $users = User::with('house.street')->get();

       return response()->json($users);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $request->validate([
            'resident_type' => 'sometimes|in:inquilino,residente',
        ]);

        $user = User::findOrFail($id);

        if ($request->has('house_id')) {
            $user->house_id = $request->house_id;
        }

        if ($request->has('phone')) {
            $user->phone = $request->phone;
        }

        if ($request->has('password') && $request->password != null && $request->password != '') {
            $user->password = bcrypt($request->password);
        }

        if ($request->has('is_primary')) {
            if ($request->is_primary && $user->house_id) {
                // Reset other users in the same house
                User::where('house_id', $user->house_id)
                    ->where('id', '!=', $user->id)
                    ->update(['is_primary' => false]);
            }
            $user->is_primary = $request->is_primary;
        }

        if ($request->has('resident_type')) {
            $user->resident_type = $request->resident_type;
        }

        $user->save();

        return response()->json(['message' => 'User updated successfully']);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        User::destroy($id);

        return response()->json(['message' => 'User deleted successfully']);
    }
}
