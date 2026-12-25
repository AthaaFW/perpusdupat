<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Visit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VisitApiController extends Controller
{
    /**
     * Return paginated visit history for the authenticated student.
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->query('per_page', 20), 1), 50);

        $visits = Visit::where('user_id', $request->user()->id)
            ->latest('visit_date')
            ->latest('id')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => collect($visits->items())->map(fn (Visit $visit) => [
                'id' => $visit->id,
                'visit_date' => $visit->visit_date?->toDateString(),
                'purpose' => $visit->purpose,
                'notes' => $visit->notes,
                'created_at' => $visit->created_at?->toIso8601String(),
            ])->values(),
            'meta' => [
                'current_page' => $visits->currentPage(),
                'last_page' => $visits->lastPage(),
                'per_page' => $visits->perPage(),
                'total' => $visits->total(),
            ],
        ]);
    }
}
