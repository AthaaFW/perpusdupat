<?php

namespace App\Http\Requests\Book;

use App\Models\Book;
use App\Models\Category;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBookRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('create', Book::class) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'golongan_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('type', Category::TYPE_GOLONGAN)],
            'kategori_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('type', Category::TYPE_KATEGORI)],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'isbn' => ['required', 'string', 'max:50', 'unique:books,isbn'],
            'title' => ['required', 'string', 'max:255'],
            'author' => ['nullable', 'string', 'max:255'],
            'publisher' => ['nullable', 'string', 'max:255'],
            'publication_year' => ['nullable', 'integer', 'min:1800', 'max:'.(date('Y') + 1)],
            'jumlah_halaman' => ['nullable', 'integer', 'min:1', 'max:99999'],
            'rack_location' => ['nullable', 'string', 'max:50'],
            'sinopsis' => ['nullable', 'string'],
            'total_stock' => ['required', 'integer', 'min:0', 'max:10000'],
            'cover_image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $golonganId = $this->input('golongan_id');
            $kategoriId = $this->input('kategori_id');
            $categoryId = $this->input('category_id');

            if (filled($golonganId) && filled($kategoriId)) {
                $validator->errors()->add('golongan_id', 'Pilih salah satu antara Golongan atau Kategori, tidak boleh keduanya.');
                $validator->errors()->add('kategori_id', 'Pilih salah satu antara Golongan atau Kategori, tidak boleh keduanya.');
            } elseif (blank($golonganId) && blank($kategoriId) && blank($categoryId)) {
                $validator->errors()->add('golongan_id', 'Minimal harus memilih salah satu: Golongan atau Kategori.');
            }
        });
    }

    /**
     * Custom attribute names.
     */
    public function attributes(): array
    {
        return [
            'golongan_id' => 'Golongan',
            'kategori_id' => 'Kategori',
            'category_id' => 'Golongan / Kategori',
            'isbn' => 'ISBN',
            'title' => 'Judul Buku',
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publication_year' => 'Tahun Terbit',
            'jumlah_halaman' => 'Jumlah Halaman',
            'rack_location' => 'Lokasi Rak',
            'sinopsis' => 'Sinopsis',
            'total_stock' => 'Jumlah Stok',
            'cover_image' => 'Sampul Buku',
        ];
    }
}
