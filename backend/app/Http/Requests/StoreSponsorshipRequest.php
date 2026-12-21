<?php

namespace App\Http\Requests;

use App\Models\Sponsorship;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use App\Rules\MaxText;

class StoreSponsorshipRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('update', $this->route('event'));

        return true;
    }

    public function rules(): array
    {
        $event = $this->route('event');

        return [
            'sponsor_id' => [
                'required',
                'integer',
                Rule::exists('sponsors', 'sponsor_id'),
                // Satu sponsor hanya punya satu kesepakatan per event
                Rule::unique('sponsorships', 'sponsor_id')->where('event_id', $event->event_id),
            ],
            'package_name' => ['required', 'string', 'max:255'],
            'value' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'status' => ['required', Rule::in(Sponsorship::STATUSES)],
            'obligations' => ['nullable', 'string', new MaxText(2000)],
        ];
    }

    public function messages(): array
    {
        return [
            'sponsor_id.required' => 'Sponsor wajib dipilih.',
            'sponsor_id.exists' => 'Sponsor tidak ditemukan.',
            'sponsor_id.unique' => 'Sponsor ini sudah punya kesepakatan di event ini. Ubah kesepakatan yang ada.',
            'package_name.required' => 'Nama paket wajib diisi.',
            'value.required' => 'Nilai kesepakatan wajib diisi.',
            'value.numeric' => 'Nilai kesepakatan harus berupa angka.',
            'value.min' => 'Nilai kesepakatan tidak boleh negatif.',
            'value.max' => 'Nilai kesepakatan terlalu besar.',
            'status.required' => 'Status wajib dipilih.',
            'status.in' => 'Status tidak dikenal.',
        ];
    }
}