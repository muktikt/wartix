<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Models\TicketCategory;
use App\Services\SuccessfulCategoryMatcher;
use App\Services\SuccessOrderService;
use PHPUnit\Framework\TestCase;

class SuccessfulCategoryMatcherTest extends TestCase
{
    public function test_it_matches_a_backup_category_by_keyword(): void
    {
        $categories = collect([
            $this->category(1, 'VIP', 'vip'),
            $this->category(2, 'CAT 1', 'cat1'),
            $this->category(3, 'CAT 2', 'cat2'),
        ]);

        $result = (new SuccessfulCategoryMatcher)->match($categories, 'cat2');

        $this->assertSame(3, $result['category']?->id);
        $this->assertNull($result['reason']);
    }

    public function test_cat_10_does_not_match_cat_1(): void
    {
        $categories = collect([
            $this->category(1, 'CAT 1', 'cat1'),
            $this->category(2, 'CAT 10', 'cat10'),
        ]);

        $result = (new SuccessfulCategoryMatcher)->match(
            $categories,
            packageName: 'Concert Ticket - CAT 10',
        );

        $this->assertSame(2, $result['category']?->id);
    }

    public function test_longest_nested_category_name_wins(): void
    {
        $categories = collect([
            $this->category(1, 'CAT'),
            $this->category(2, 'CAT 1'),
        ]);

        $result = (new SuccessfulCategoryMatcher)->match(
            $categories,
            rawReport: 'Success package CAT 1 for customer@example.com',
        );

        $this->assertSame(2, $result['category']?->id);
    }

    public function test_separate_category_mentions_are_ambiguous(): void
    {
        $categories = collect([
            $this->category(1, 'VIP'),
            $this->category(2, 'CAT 1'),
        ]);

        $result = (new SuccessfulCategoryMatcher)->match(
            $categories,
            rawReport: 'Choices were VIP and CAT 1; payment successful.',
        );

        $this->assertNull($result['category']);
        $this->assertStringContainsString('ambigu', $result['reason']);
    }

    public function test_unknown_category_requires_review_instead_of_primary_fallback(): void
    {
        $categories = collect([
            $this->category(1, 'VIP'),
            $this->category(2, 'CAT 1'),
        ]);

        $result = (new SuccessfulCategoryMatcher)->match(
            $categories,
            rawReport: 'Payment successful for customer@example.com',
        );

        $this->assertNull($result['category']);
        $this->assertStringContainsString('tidak dikenali', $result['reason']);
    }

    public function test_single_choice_is_the_only_possible_successful_category(): void
    {
        $result = (new SuccessfulCategoryMatcher)->match(
            collect([$this->category(7, 'VIP')]),
            rawReport: 'Payment successful',
        );

        $this->assertSame(7, $result['category']?->id);
    }

    public function test_fee_and_qris_totals_follow_successful_category_and_qty(): void
    {
        $order = new Order(['qty' => 4]);
        $service = new SuccessOrderService;

        $feeOnly = $this->category(2, 'CAT 2', feePerTicket: 200000);
        $this->assertSame([
            'service_fee_total' => 800000,
            'ticket_price_total' => 0,
            'grand_total' => 800000,
        ], $service->totals($order, $feeOnly));

        $fullPayment = $this->category(
            3,
            'CAT 1',
            feePerTicket: 250000,
            ticketPrice: 1000000,
            paymentMode: 'full_payment',
        );
        $this->assertSame([
            'service_fee_total' => 1000000,
            'ticket_price_total' => 4000000,
            'grand_total' => 5000000,
        ], $service->totals($order, $fullPayment));

        $customPayment = $this->category(
            4,
            'VIP',
            feePerTicket: 300000,
            paymentMode: 'custom_payment',
            customPaymentAmount: 1500000,
        );
        $this->assertSame(1500000, $service->totals($order, $customPayment)['grand_total']);
    }

    private function category(
        int $id,
        string $name,
        ?string $keyword = null,
        int $feePerTicket = 0,
        int $ticketPrice = 0,
        string $paymentMode = 'service_fee_only',
        ?int $customPaymentAmount = null,
    ): TicketCategory {
        $category = new TicketCategory([
            'name' => $name,
            'keyword' => $keyword,
            'fee_per_ticket' => $feePerTicket,
            'ticket_price' => $ticketPrice,
            'payment_mode' => $paymentMode,
            'custom_payment_amount' => $customPaymentAmount,
        ]);
        $category->id = $id;

        return $category;
    }
}
