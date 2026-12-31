<?php

namespace App\Http\Controllers;

use App\Models\Enquiry;
use App\Models\User;
use App\Notifications\EnquiryReceived;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

class EnquiryController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'submission' => 'required|uuid',
            'name' => 'required|string|max:120',
            'email' => 'required|string|email|max:255',
            'subject' => 'required|string|max:180',
            'message' => 'required|string|max:5000',
            'website' => 'prohibited',
        ]);
        unset($data['website']);

        DB::transaction(function () use ($data) {
            $enquiry = Enquiry::query()->createOrFirst(['submission' => $data['submission']], $data);
            if ($enquiry->wasRecentlyCreated) {
                $admins = User::where('role', User::ROLE_ADMIN)->where('status', User::STATUS_ACTIVE)->get();
                Notification::send($admins, new EnquiryReceived($enquiry->id));
            }
        }, 3);

        return redirect()->route('contact')->with('sent', 'Thank you. Your enquiry has been received.');
    }

    public function index(Request $request)
    {
        $request->validate(['q' => 'nullable|string|max:120', 'status' => ['nullable', Rule::in(Enquiry::STATUSES)]]);
        $items = Enquiry::query()->select(['id', 'name', 'subject', 'email', 'status', 'created_at'])->when($request->filled('status'), fn ($query) => $query->where('status', $request->status))
            ->when($request->filled('q'), function ($query) use ($request) {
                $pattern = '%'.$request->input('q').'%';
                $query->where(fn ($q) => $q->where('name', 'like', $pattern)
                    ->orWhere('email', 'like', $pattern)->orWhere('subject', 'like', $pattern)
                    ->orWhere('message', 'like', $pattern));
            })->latest('id')->paginate(15)->withQueryString();

        return view('admin.enquiries', compact('items'));
    }

    public function show(Enquiry $enquiry)
    {
        return view('admin.enquiries', compact('enquiry'));
    }

    public function update(Request $request, Enquiry $enquiry)
    {
        $enquiry->status = $request->validate(['status' => ['required', Rule::in(Enquiry::STATUSES)]])['status'];
        $enquiry->save();

        return redirect()->route('admin.enquiries.show', $enquiry)->with('saved', 'Status updated.');
    }
}
