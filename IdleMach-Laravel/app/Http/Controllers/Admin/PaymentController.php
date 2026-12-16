<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;

use App\Models\Payment;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');

        $payments = Payment::query()
            ->with([
                'booking:id,booking_number,buyer_id,machine_id,total_amount',
                'booking.buyer:id,name,email',
                'booking.machine:id,name,machine_code',
            ])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('payment_reference', 'like', '%'.$search.'%')
                        ->orWhere('transaction_id', 'like', '%'.$search.'%')
                        ->orWhere('payment_method', 'like', '%'.$search.'%')
                        ->orWhereHas('booking', fn ($q) => $q->where('booking_number', 'like', '%'.$search.'%'))
                        ->orWhereHas('booking.buyer', fn ($q) => $q->where('name', 'like', '%'.$search.'%'));
                });
            })
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $statuses = Payment::query()->select('status')->distinct()->orderBy('status')->pluck('status');

        $summary = [
            'total' => Payment::query()->count(),
            'successful' => Payment::query()->where('status', 'successful')->count(),
            'failed' => Payment::query()->where('status', 'failed')->count(),
            'pending' => Payment::query()->where('status', 'pending')->count(),
            'successful_amount' => (string) (Payment::query()->where('status', 'successful')->sum('amount') ?? '0.00'),
        ];

        return view('admin.payments', [
            'payments' => $payments,
            'statuses' => $statuses,
            'search' => $search,
            'status' => $status,
            'summary' => $summary,
        ]);
    }
}
