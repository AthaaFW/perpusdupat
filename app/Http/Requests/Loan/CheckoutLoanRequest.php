<?php

namespace App\Http\Requests\Loan;

use App\Http\Controllers\CartController;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Replaces StoreLoanRequest. The books come from the session cart,
 * so only borrower and optional dates are validated here.
 */
class CheckoutLoanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authorization handled by Gate in the controller.
    }

    public function rules(): array
    {
        return [
            'book_ids' => ['nullable', 'array', 'max:'.CartController::MAX_ITEMS],
            'book_ids.*' => ['integer', 'exists:books,id'],
            'quantities' => ['nullable', 'array'],
            'quantities.*' => ['integer', 'min:1', 'max:100'],
            'loan_type' => ['nullable', 'in:reguler,kelas'],
            'class_name' => ['nullable', 'required_if:loan_type,kelas', 'string', 'max:50'],
            'nis_nip' => ['nullable', 'string', 'max:50'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'loan_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:loan_date'],
        ];
    }

    public function messages(): array
    {
        return [
            'book_ids.max' => 'Maksimal '.CartController::MAX_ITEMS.' judul buku dalam sekali pengajuan peminjaman.',
            'class_name.required_if' => 'Nama kelas wajib diisi untuk peminjaman per kelas (Ketua Kelas).',
            'quantities.*.min' => 'Jumlah eksemplar minimal 1.',
            'quantities.*.max' => 'Jumlah eksemplar maksimal 100 per judul.',
        ];
    }
}
