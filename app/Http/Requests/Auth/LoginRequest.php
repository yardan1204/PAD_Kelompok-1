<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi form login. Hanya tamu (belum login) yang boleh mengirim form ini;
 * Batas percobaan berlaku untuk username dan IP.
 */
class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() === null;
    }

    public function identifierField(): string
    {
        return $this->has('email') && ! $this->has('username') ? 'email' : 'username';
    }

    public function rules(): array
    {
        return [
            $this->identifierField() => $this->identifierField() === 'email'
                ? ['required', 'string', 'email', 'max:255']
                : ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ];
    }

    /** @return array{email:?string,password:string} */
    public function credentials(): array
    {
        $identifier = $this->validated($this->identifierField());
        $email = $identifier;

        // Alamat lengkap juga diterima bila beberapa domain memakai username yang sama.
        if (! str_contains($identifier, '@')) {
            $prefix = strtr(mb_strtolower($identifier), ['!' => '!!', '%' => '!%', '_' => '!_']);
            $matches = User::query()
                ->whereRaw("LOWER(email) LIKE ? ESCAPE '!'", [$prefix . '@%'])
                ->limit(2)->pluck('email');
            $email = $matches->count() === 1 ? $matches->first() : null;
        }

        return ['email' => $email, 'password' => $this->validated('password')];
    }
}
