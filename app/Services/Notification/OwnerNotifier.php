<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Mail\OwnerAlert;
use App\Models\Booking;
use App\Models\OccasionRequest;
use App\Models\Place;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Internal email alerts to the business owners on important events. Disabled
 * (no-op) unless OWNER_EMAILS is configured. Failures are swallowed so an email
 * hiccup never breaks the booking/place flow it's attached to.
 */
final class OwnerNotifier
{
    /** A guest paid and the booking is confirmed — revenue. */
    public function bookingPaid(Booking $booking): void
    {
        $this->send('💰 New booking — '.$booking->reference, [
            'A booking was just paid and confirmed.',
            'Reference: '.$booking->reference,
            'Place: '.($booking->place?->title ?? '—'),
            'Dates: '.$booking->start_date?->toDateString().' → '.$booking->end_date?->toDateString(),
            'Amount: SR '.number_format($booking->total_amount / 100, 2),
            'Guest: '.($booking->guest?->phone ?? '—'),
        ]);
    }

    /** Moyasar invoice/payment init failed for a booking. */
    public function paymentFailed(Booking $booking, string $error): void
    {
        $this->send('⚠️ Payment failed — '.$booking->reference, [
            'A booking payment could not be started.',
            'Reference: '.$booking->reference,
            'Place: '.($booking->place?->title ?? '—'),
            'Amount: SR '.number_format($booking->total_amount / 100, 2),
            'Guest: '.($booking->guest?->phone ?? '—'),
            'Error: '.$error,
        ]);
    }

    /** A host submitted/resubmitted a listing that needs review. */
    public function placeSubmitted(Place $place): void
    {
        $this->send('🏠 New place submitted — '.($place->title ?? $place->id), [
            'A place was submitted for review.',
            'Place: '.($place->title ?? '—'),
            'Place ID: '.$place->id,
            'Host: '.($place->host?->name ?? '—').' ('.($place->host?->phone ?? '—').')',
        ]);
    }

    /** A guest shared an occasion idea — the events team must call back. */
    public function occasionRequested(OccasionRequest $request): void
    {
        $details = $request->details ?? [];

        $this->send('🎉 New occasion request — '.$request->occasion_type, [
            'A guest shared an occasion idea. They were promised a call within minutes with suggestions.',
            'Occasion: '.$request->occasion_type.($request->detail('occasion_type_other') !== null
                ? ' ('.$request->detail('occasion_type_other').')'
                : ''),
            'Guests: '.($request->detail('guests') ?? '—'),
            'Needs: '.(($details['needs'] ?? []) === [] ? '—' : implode(', ', $details['needs'])),
            'Venue: '.($request->detail('venue_status') ?? '—'),
            'Notes: '.($request->detail('notes') ?? '—'),
            'Guest: '.($request->user?->name ?? '—').' ('.($request->user?->phone ?? '—').')',
            'Request ID: '.$request->id,
        ]);
    }

    /** A guest paid an occasion deposit — the app promised contact within 24 hours. */
    public function occasionDepositPaid(OccasionRequest $request): void
    {
        $this->send('💰 Occasion deposit paid — '.$request->occasion_type, [
            'A guest paid the occasion deposit. The app promised them contact within 24 hours.',
            'Deposit: SR '.number_format(((int) $request->deposit_amount) / 100, 2),
            'Occasion: '.$request->occasion_type,
            'Event date: '.($request->event_date?->toDateString() ?? '—'),
            'Theme: '.($request->color_theme ?? '—'),
            'Items: '.(($request->items ?? []) === [] ? '—' : implode(', ', $request->items)),
            'Estimate: '.($request->estimate_min_sar !== null
                ? 'SR '.$request->estimate_min_sar.'–'.$request->estimate_max_sar
                : '—'),
            'Guest: '.($request->user?->name ?? '—').' ('.($request->user?->phone ?? '—').')',
            'Request ID: '.$request->id,
        ]);
    }

    /**
     * @param  list<string>  $lines
     */
    private function send(string $subject, array $lines): void
    {
        $emails = config('owner.emails', []);

        if ($emails === []) {
            return; // owner alerts disabled
        }

        try {
            Mail::to($emails)->queue(new OwnerAlert($subject, $lines));
        } catch (Throwable $e) {
            Log::warning('Owner alert failed', ['subject' => $subject, 'error' => $e->getMessage()]);
        }
    }
}
