<?php

namespace Tests\Unit;

use App\Modules\ServiceBooking\Enums\BookingStatus;
use App\Modules\ServiceBooking\Enums\OfferStatus;
use App\Modules\ServiceBooking\Enums\PaymentStatus;
use App\Modules\ServiceBooking\Enums\ProviderStatus;
use App\Modules\ServiceBooking\Enums\QuotationStatus;
use App\Modules\ServiceBooking\Enums\RefundStatus;
use App\Modules\ServiceBooking\Support\InvalidTransition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ServiceMarketplaceStateMachineTest extends TestCase
{
    public static function machines(): array
    {
        return [
            'booking' => [BookingStatus::class],
            'payment' => [PaymentStatus::class],
            'quotation' => [QuotationStatus::class],
            'refund' => [RefundStatus::class],
            'offer' => [OfferStatus::class],
            'provider' => [ProviderStatus::class],
        ];
    }

    /** Every state has an entry and every target is a real state (no typos, no missing states). */
    #[DataProvider('machines')]
    public function test_table_is_complete_and_targets_exist(string $enum): void
    {
        $table = $enum::transitions();
        foreach ($enum::cases() as $case) {
            $this->assertArrayHasKey($case->value, $table, "$enum::{$case->name} has no transition entry");
        }
        foreach ($table as $from => $targets) {
            foreach ($targets as $to) {
                $this->assertInstanceOf($enum, $to);
            }
        }
        $this->assertEqualsCanonicalizing(array_keys($table), array_map(fn ($c) => $c->value, $enum::cases()));
    }

    public function test_booking_happy_path_is_allowed_in_order(): void
    {
        $path = [
            BookingStatus::PendingConfirmation, BookingStatus::Confirmed, BookingStatus::ProviderAssigned,
            BookingStatus::Accepted, BookingStatus::OnTheWay, BookingStatus::Arrived, BookingStatus::InProgress,
            BookingStatus::AwaitingCustomerConfirmation, BookingStatus::Completed, BookingStatus::Closed,
        ];
        for ($i = 0; $i < count($path) - 1; $i++) {
            $this->assertTrue($path[$i]->canTransitionTo($path[$i + 1]), "{$path[$i]->value} -> {$path[$i + 1]->value}");
        }
    }

    public function test_work_cannot_start_without_arrival(): void
    {
        foreach ([BookingStatus::Confirmed, BookingStatus::ProviderAssigned, BookingStatus::Accepted, BookingStatus::OnTheWay] as $from) {
            $this->assertFalse($from->canTransitionTo(BookingStatus::InProgress), "{$from->value} must not jump to in_progress");
        }
        $this->assertTrue(BookingStatus::Arrived->canTransitionTo(BookingStatus::InProgress));
    }

    public function test_completed_booking_never_silently_reopens(): void
    {
        $reopen = [BookingStatus::PendingConfirmation, BookingStatus::Confirmed, BookingStatus::InProgress, BookingStatus::Accepted];
        foreach ($reopen as $to) {
            $this->assertFalse(BookingStatus::Completed->canTransitionTo($to));
            $this->assertFalse(BookingStatus::Closed->canTransitionTo($to));
        }
        // the only route out of completed is the explicit dispute path
        $this->assertSame([BookingStatus::Closed, BookingStatus::Disputed], BookingStatus::Completed->allowedNext());
    }

    public function test_terminal_states(): void
    {
        foreach ([BookingStatus::Cancelled, BookingStatus::Rejected, BookingStatus::Expired, BookingStatus::Failed, BookingStatus::Closed] as $s) {
            $this->assertTrue($s->isTerminal(), $s->value);
        }
        $this->assertTrue(QuotationStatus::CustomerAccepted->isTerminal());
        $this->assertTrue(RefundStatus::Processed->isTerminal());
    }

    public function test_invalid_transition_throws_with_machine_and_states(): void
    {
        try {
            BookingStatus::Completed->assertCanTransitionTo(BookingStatus::Confirmed);
            $this->fail('expected InvalidTransition');
        } catch (InvalidTransition $e) {
            $this->assertSame('completed', $e->from);
            $this->assertSame('confirmed', $e->to);
            $this->assertStringContainsString('BookingStatus', $e->getMessage());
        }
    }

    public function test_only_an_accepted_quotation_authorises_work(): void
    {
        foreach (QuotationStatus::cases() as $s) {
            $this->assertSame($s === QuotationStatus::CustomerAccepted, $s->authorisesWork(), $s->value);
        }
        $this->assertFalse(QuotationStatus::Rejected->canTransitionTo(QuotationStatus::CustomerAccepted));
        $this->assertFalse(QuotationStatus::CustomerAccepted->canTransitionTo(QuotationStatus::Revised));
    }

    public function test_refund_is_independent_and_ordered(): void
    {
        $this->assertTrue(RefundStatus::Pending->canTransitionTo(RefundStatus::Approved));
        $this->assertFalse(RefundStatus::Pending->canTransitionTo(RefundStatus::Processed), 'cannot skip approval/processing');
        $this->assertTrue(RefundStatus::Failed->canTransitionTo(RefundStatus::Processing), 'failed refunds can be retried');
    }

    public function test_payment_partial_refunds_can_repeat_but_refunded_is_final(): void
    {
        $this->assertTrue(PaymentStatus::PartiallyRefunded->canTransitionTo(PaymentStatus::PartiallyRefunded));
        $this->assertTrue(PaymentStatus::Refunded->isTerminal());
        $this->assertFalse(PaymentStatus::Pending->canTransitionTo(PaymentStatus::Refunded));
    }

    public function test_only_approved_provider_can_receive_work(): void
    {
        foreach (ProviderStatus::cases() as $s) {
            $this->assertSame($s === ProviderStatus::Approved, $s->canReceiveWork(), $s->value);
        }
        $this->assertFalse(ProviderStatus::Submitted->canTransitionTo(ProviderStatus::Approved), 'must pass review first');
    }

    public function test_offer_resolves_once(): void
    {
        foreach ([OfferStatus::Accepted, OfferStatus::Rejected, OfferStatus::Expired, OfferStatus::Cancelled] as $s) {
            $this->assertTrue($s->isTerminal());
        }
    }
}
