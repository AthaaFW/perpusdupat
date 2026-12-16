<?php

namespace App\Http\Requests\Api;

use App\Models\Category;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class IsbnScanRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // Authorized via Sanctum token middleware
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'isbn' => ['required', 'string', 'max:50'],
            'title' => ['required', 'string', 'max:255'],
            'author' => ['nullable', 'string', 'max:255'],
            'publisher' => ['nullable', 'string', 'max:255'],
            'publication_year' => ['nullable', 'integer', 'min:1800', 'max:'.(date('Y') + 1)],
            'jumlah_halaman' => ['nullable', 'integer', 'min:1', 'max:99999'],
            'golongan_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('type', Category::TYPE_GOLONGAN)],
            'kategori_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('type', Category::TYPE_KATEGORI)],
            'category_id' => ['nullable', 'exists:categories,id'],
            'rack_location' => ['nullable', 'string', 'max:50'],
            'sinopsis' => ['nullable', 'string'],
            'stock' => ['required', 'integer', 'min:1', 'max:1000'],
            'cover_image' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $golonganId = $this->input('golongan_id');
            $kategoriId = $this->input('kategori_id');

            if (filled($golonganId) && filled($kategoriId)) {
                $validator->errors()->add('golongan_id', 'Pilih salah satu antara Golongan atau Kategori, tidak boleh keduanya.');
                $validator->errors()->add('kategori_id', 'Pilih salah satu antara Golongan atau Kategori, tidak boleh keduanya.');
            }
        });
    }

    /**
     * Handle a failed validation attempt with JSON envelope.
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => 'Validasi data pemindaian ISBN gagal.',
            'errors' => $validator->errors(),
        ], 422));
    }
}
