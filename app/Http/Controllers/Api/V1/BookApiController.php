<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\IsbnScanRequest;
use App\Models\Book;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BookApiController extends Controller
{
    /**
     * Paginated book catalog with search, category, and availability filters.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Book::with('category:id,code,name,type,is_bulk_loanable')
            ->search($request->query('search'));

        if ($categoryId = $request->query('category_id')) {
            $query->where('category_id', (int) $categoryId);
        }

        if ($request->boolean('available')) {
            $query->available();
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 50);
        $books = $query->orderBy('title')->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $books->items(),
            'meta' => [
                'current_page' => $books->currentPage(),
                'last_page' => $books->lastPage(),
                'per_page' => $books->perPage(),
                'total' => $books->total(),
            ],
        ]);
    }

    /**
     * Show full details for a single book.
     */
    public function show(Book $book): JsonResponse
    {
        $book->load('category:id,code,name,type,is_bulk_loanable');

        return response()->json([
            'success' => true,
            'data' => $book,
        ]);
    }

    /**
     * List available Golongan and Kategori for the mobile scanner app.
     */
    public function categories(): JsonResponse
    {
        $all = Category::orderBy('code')->orderBy('name')->get(['id', 'code', 'name', 'type', 'is_bulk_loanable']);

        return response()->json([
            'success' => true,
            'golongan' => $all->where('type', Category::TYPE_GOLONGAN)->values(),
            'kategori' => $all->where('type', Category::TYPE_KATEGORI)->values(),
            'categories' => $all->values(),
        ]);
    }

    /**
     * Check whether an ISBN already exists in the library catalog.
     */
    public function checkIsbn(string $isbn): JsonResponse
    {
        $cleanIsbn = preg_replace('/[^0-9Xx]/', '', trim($isbn));
        $book = Book::where('isbn', $cleanIsbn)->first();

        if (! $book) {
            return response()->json(['exists' => false]);
        }

        return response()->json([
            'exists' => true,
            'book' => [
                'id' => $book->id,
                'isbn' => $book->isbn,
                'title' => $book->title,
                'author' => $book->author,
                'publisher' => $book->publisher,
                'publication_year' => $book->publication_year,
                'jumlah_halaman' => $book->jumlah_halaman,
                'sinopsis' => $book->sinopsis,
                'cover_url' => $book->cover_url,
                'total_stock' => $book->total_stock,
                'available_stock' => $book->available_stock,
                'category_id' => $book->category_id,
            ],
        ]);
    }

    /**
     * Process scanned ISBN payload from Mobile App Scanner node.
     *
     * Behavior:
     * - If ISBN exists: Increment total_stock & available_stock, update metadata.
     * - If ISBN does not exist: Create new book record.
     */
    public function scanIsbn(IsbnScanRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $isbn = $validated['isbn'];
        $stockToAdd = (int) $validated['stock'];

        // Ensure category exists or fallback
        $categoryId = $validated['golongan_id'] ?? $validated['kategori_id'] ?? $validated['category_id'] ?? null;
        if (! $categoryId) {
            $defaultCategory = Category::firstOrCreate(
                ['code' => '000'],
                ['name' => 'Karya Umum / Koleksi Utama']
            );
            $categoryId = $defaultCategory->id;
        }

        $existingBook = Book::where('isbn', $isbn)->first();

        if ($existingBook) {
            // Existing book: increment stock and optionally update metadata
            $updatedBook = DB::transaction(function () use ($existingBook, $validated, $stockToAdd, $categoryId) {
                $existingBook->total_stock += $stockToAdd;
                $existingBook->available_stock += $stockToAdd;

                // Update non-empty fields
                if (! empty($validated['title'])) {
                    $existingBook->title = $validated['title'];
                }
                if (! empty($validated['author'])) {
                    $existingBook->author = $validated['author'];
                }
                if (! empty($validated['publisher'])) {
                    $existingBook->publisher = $validated['publisher'];
                }
                if (! empty($validated['publication_year'])) {
                    $existingBook->publication_year = $validated['publication_year'];
                }
                if (array_key_exists('jumlah_halaman', $validated)) {
                    $existingBook->jumlah_halaman = $validated['jumlah_halaman'];
                }
                if (! empty($validated['rack_location'])) {
                    $existingBook->rack_location = $validated['rack_location'];
                }
                if (array_key_exists('sinopsis', $validated)) {
                    $existingBook->sinopsis = $validated['sinopsis'];
                }
                if (! empty($validated['cover_image'])) {
                    $existingBook->cover_image = $validated['cover_image'];
                }
                $existingBook->category_id = $categoryId;
                $existingBook->save();

                return $existingBook;
            });

            return response()->json([
                'success' => true,
                'message' => "Stok buku '{$updatedBook->title}' (ISBN: {$isbn}) berhasil ditambahkan sebanyak {$stockToAdd} eks.",
                'data' => [
                    'id' => $updatedBook->id,
                    'isbn' => $updatedBook->isbn,
                    'title' => $updatedBook->title,
                    'author' => $updatedBook->author,
                    'publisher' => $updatedBook->publisher,
                    'publication_year' => $updatedBook->publication_year,
                    'jumlah_halaman' => $updatedBook->jumlah_halaman,
                    'category_id' => $updatedBook->category_id,
                    'rack_location' => $updatedBook->rack_location,
                    'sinopsis' => $updatedBook->sinopsis,
                    'cover_image' => $updatedBook->cover_image,
                    'cover_url' => $updatedBook->cover_url,
                    'total_stock' => $updatedBook->total_stock,
                    'available_stock' => $updatedBook->available_stock,
                    'action' => 'stock_incremented',
                ],
            ], 200);
        }

        // Create new book
        $newBook = DB::transaction(function () use ($validated, $stockToAdd, $categoryId) {
            return Book::create([
                'isbn' => $validated['isbn'],
                'title' => $validated['title'],
                'author' => $validated['author'] ?? 'Anonim',
                'publisher' => $validated['publisher'] ?? '-',
                'publication_year' => $validated['publication_year'] ?? date('Y'),
                'jumlah_halaman' => $validated['jumlah_halaman'] ?? null,
                'category_id' => $categoryId,
                'rack_location' => $validated['rack_location'] ?? '-',
                'sinopsis' => $validated['sinopsis'] ?? null,
                'cover_image' => $validated['cover_image'] ?? null,
                'total_stock' => $stockToAdd,
                'available_stock' => $stockToAdd,
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => "Buku baru '{$newBook->title}' (ISBN: {$newBook->isbn}) berhasil didaftarkan.",
            'data' => [
                'id' => $newBook->id,
                'isbn' => $newBook->isbn,
                'title' => $newBook->title,
                'author' => $newBook->author,
                'publisher' => $newBook->publisher,
                'publication_year' => $newBook->publication_year,
                'jumlah_halaman' => $newBook->jumlah_halaman,
                'category_id' => $newBook->category_id,
                'rack_location' => $newBook->rack_location,
                'sinopsis' => $newBook->sinopsis,
                'cover_image' => $newBook->cover_image,
                'cover_url' => $newBook->cover_url,
                'total_stock' => $newBook->total_stock,
                'available_stock' => $newBook->available_stock,
                'action' => 'book_created',
            ],
        ], 201);
    }
}
