<?php

namespace App\Http\Requests;

use App\Models\Sponsorship;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use App\Rules\MaxText;

class UpdateSponsorshipRequest extends FormRequest
{
    public function authorize(): bool
    {
        $event = $this->route('sponsorship')->event;
        abort_if(! $event, 404); // event-nya sudah dihapus

        Gate::authorize('update', $event);

        return true;
    }

    /** Sponsor tidak bisa diganti; untuk sponsor lain, hapus lalu buat kesepakatan baru. */
    public function rules(): array
    {
        return [
            'package_name' => ['sometimes', 'required', 'string', 'max:255'],
            'value' => ['sometimes', 'required', 'numeric', 'min:0', 'max:999999999999'],
            'status' => ['sometimes', 'required', Rule::in(Sponsorship::STATUSES)],
            'obligations' => ['sometimes', 'nullable', 'string', new MaxText(2000)]
        ];
    }

    public function messages(): array
    {
        return [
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