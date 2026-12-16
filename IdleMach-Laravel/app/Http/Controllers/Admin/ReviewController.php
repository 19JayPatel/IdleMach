<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;

use App\Models\Review;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $rating = $request->query('rating');

        $reviews = Review::query()
            ->with([
                'reviewer:id,name,email',
                'reviewee:id,name,email',
                'booking:id,booking_number,machine_id,buyer_id',
                'booking.machine:id,name,machine_code,company_id',
                'booking.machine.company:id,company_name',
            ])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('comment', 'like', '%'.$search.'%')
                        ->orWhereHas('reviewer', fn ($q) => $q->where('name', 'like', '%'.$search.'%'))
                        ->orWhereHas('reviewee', fn ($q) => $q->where('name', 'like', '%'.$search.'%'))
                        ->orWhereHas('booking', fn ($q) => $q->where('booking_number', 'like', '%'.$search.'%'))
                        ->orWhereHas('booking.machine', fn ($q) => $q->where('name', 'like', '%'.$search.'%'));
                });
            })
            ->when(is_numeric($rating) && (int) $rating >= 1 && (int) $rating <= 5, fn ($q) => $q->where('rating', (int) $rating))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $summary = [
            'total' => Review::query()->count(),
            'average' => round((float) (Review::query()->avg('rating') ?? 0), 2),
            'five_star' => Review::query()->where('rating', 5)->count(),
        ];

        return view('admin.reviews', [
            'reviews' => $reviews,
            'search' => $search,
            'rating' => is_numeric($rating) ? (string) (int) $rating : '',
            'summary' => $summary,
        ]);
    }
}
