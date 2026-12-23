<?php

namespace App\Http\Controllers;

use App\Models\UserSetting;
use App\Http\Requests\StoreUserSettingRequest;
class UserSettingController extends Controller
{
    /** Settings are on the profile page now; old links still work. */
    public function index()
    {
        return redirect()->route('profile.edit');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreUserSettingRequest $request)
    {
        $userSettingData = $request->validated();

        // First array = lookup keys, second = values. Passing a single array
        // made every theme change insert a new row instead of updating.
        UserSetting::updateOrCreate(
            ['user_id' => auth()->id()],
            ['theme' => $userSettingData['theme']]
        );

        return redirect()->back()->with('success', 'Settings saved successfully.');
    }

}
