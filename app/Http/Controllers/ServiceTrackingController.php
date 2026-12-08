<?php

namespace App\Http\Controllers;

use App\Models\ServiceTicket;

class ServiceTrackingController extends Controller
{
    public function show(string $token)
    {
        $ticket = $this->findTicket($token);

        return view('guest.tracking.show', [
            'ticket' => $ticket, 'statuses' => ServiceTicket::STATUSES,
        ]);
    }

    public function status(string $token)
    {
        $ticket = $this->findTicket($token);

        return response()->json([
            'status' => $ticket->status,
            'status_label' => $ticket->statusLabel(),
            'catatan' => $ticket->catatan,
            'updated_at' => $ticket->updated_at->toIso8601String(),
        ]);
    }

    private function findTicket(string $token): ServiceTicket
    {
        return ServiceTicket::where('tracking_token_hash', hash('sha256', $token))->firstOrFail();
    }
}
