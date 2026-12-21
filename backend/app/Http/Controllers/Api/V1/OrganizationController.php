<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrganizationResource;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class OrganizationController extends Controller
{
    public function show(): OrganizationResource
    {
        return new OrganizationResource(Organization::current());
    }

    public function update(Request $request): OrganizationResource
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'contact_email' => ['nullable', 'email', 'max:255'],
        ]);

        $organization = Organization::current();
        $organization->update($data);

        return new OrganizationResource($organization->refresh());
    }

    public function uploadLogo(Request $request): OrganizationResource
    {
        $request->validate([
            'logo' => ['required', 'image', 'mimes:png,jpg,jpeg', 'max:2048'],
        ]);

        $organization = Organization::current();

        if ($organization->logo_path) {
            Storage::disk('public')->delete($organization->logo_path);
        }

        $organization->update([
            'logo_path' => $request->file('logo')->store('logos', 'public'),
        ]);

        return new OrganizationResource($organization->refresh());
    }
}