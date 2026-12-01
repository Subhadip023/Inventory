<?php

namespace App\Http\Controllers;

use App\Models\UserSetting;
use App\Http\Requests\StoreUserSettingRequest;
use Inertia\Inertia;
class UserSettingController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return Inertia::render('Users/Settings');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreUserSettingRequest $request)
    {
        $userSettingData = $request->validated();
        session(['theme_mode' => $userSettingData['theme']]);

        // First array = lookup keys, second = values. Passing a single array
        // made every theme change insert a new row instead of updating.
        UserSetting::updateOrCreate(
            ['user_id' => auth()->id()],
            ['theme' => $userSettingData['theme']]
        );

        return redirect()->back()->with('success', 'Settings saved successfully.');
    }

}
