<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class SupportController extends Controller
{
    public function index()
    {
        abort_unless(Auth::check(), 403);

        $tickets = SupportTicket::query()
            ->where('user_id', Auth::id())
            ->with('latestReply')
            ->latest()
            ->paginate(15);

        return view('customer.support.index', compact('tickets'));
    }

    public function create()
    {
        abort_unless(Auth::check(), 403);

        return view('customer.support.create', [
            'orderId' => request('order_id'),
            'service' => request('service', 'parcel'),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless(Auth::check(), 403);

        $validated = $request->validate([
            'subject' => 'required|string|max:180',
            'category' => 'required|in:order_issue,payment_issue,technical_support,account_issue,general_inquiry,live_chat',
            'priority' => 'required|in:low,medium,high,urgent',
            'description' => 'required|string|max:5000',
            'order_id' => 'nullable|string|max:80',
            'service' => 'nullable|string|max:40',
            'attachment' => 'nullable|file|max:5120',
        ]);

        $attachment = $request->hasFile('attachment')
            ? $request->file('attachment')->store('support-tickets', 'public')
            : null;

        $description = $validated['description'];
        if (! empty($validated['service']) || ! empty($validated['order_id'])) {
            $description .= "\n\nContext: Service=" . ($validated['service'] ?? 'general') .
                ', Order=' . ($validated['order_id'] ?? 'not provided');
        }

        $ticket = SupportTicket::create([
            'user_id' => Auth::id(),
            'requester_role' => 'customer',
            'ticket_number' => 'TKT-' . now()->format('Ymd') . '-' . Str::upper(Str::random(6)),
            'subject' => $validated['subject'],
            'category' => $validated['category'],
            'priority' => $validated['priority'],
            'description' => $description,
            'attachment' => $attachment,
            'status' => 'open',
        ]);

        return redirect()->route('support.show', $ticket->id)
            ->with('success', 'Support ticket created successfully.');
    }

    public function show($id)
    {
        abort_unless(Auth::check(), 403);

        $ticket = SupportTicket::query()
            ->where('user_id', Auth::id())
            ->with(['replies.user'])
            ->findOrFail($id);

        return view('customer.support.show', compact('ticket'));
    }

    public function reply($id, Request $request)
    {
        abort_unless(Auth::check(), 403);

        $ticket = SupportTicket::query()
            ->where('user_id', Auth::id())
            ->findOrFail($id);

        $validated = $request->validate([
            'message' => 'required|string|max:5000',
            'attachment' => 'nullable|file|max:5120',
        ]);

        $attachment = $request->hasFile('attachment')
            ? $request->file('attachment')->store('support-replies', 'public')
            : null;

        SupportTicketReply::create([
            'ticket_id' => $ticket->id,
            'user_id' => Auth::id(),
            'message' => $validated['message'],
            'attachment' => $attachment,
            'is_admin_reply' => false,
        ]);

        if (in_array($ticket->status, ['resolved', 'closed'], true)) {
            $ticket->update(['status' => 'open']);
        }

        return back()->with('success', 'Reply sent.');
    }

    public function updateStatus($id, Request $request)
    {
        abort(404);
    }

    public function assign($id, Request $request)
    {
        abort(404);
    }

    public function bulkUpdate(Request $request)
    {
        abort(404);
    }

    public function destroy($id)
    {
        abort(404);
    }
}
