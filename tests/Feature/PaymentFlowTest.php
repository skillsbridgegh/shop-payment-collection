<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentFlowTest extends TestCase
{
    use RefreshDatabase;

    private array $form = [
        'name' => 'Kofi Mensah', 'phone' => '024 123 4567', 'shop_name' => 'Kofi Spare Parts',
        'momo_number' => '+233 24 123 4567', 'channel' => 'mtn_gh_rec',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        config(['app.url' => 'https://pay.test', 'hubtel' => [
            'pos_sales_id' => '11684', 'api_id' => 'id', 'api_key' => 'key',
            'base_url' => 'https://hubtel.test/api/proxy', 'price' => 150.0, 'admin_password' => 'letmein',
        ]]);
        Http::preventStrayRequests();
    }

    private function fakeHubtel(string $verify = '0001', string $cancel = '0000'): void
    {
        $n = 0;
        Http::fake([
            '*/create-invoice' => function () use (&$n) {
                return Http::response(['responseCode' => '0001', 'message' => 'ok', 'data' => [
                    'recurringInvoiceId' => 'inv'.++$n, 'requestId' => 'req'.$n, 'otpPrefix' => 'OQDM']]);
            },
            '*/verify-invoice' => Http::response(['responseCode' => $verify, 'message' => '', 'data' => []]),
            '*/cancel-invoice/*' => Http::response(['responseCode' => $cancel, 'message' => '']),
        ]);
    }

    private function subscription(array $attributes = []): Subscription
    {
        return Subscription::create($attributes + [
            'name' => 'Kofi Mensah', 'phone' => '233241234567', 'shop_name' => 'Kofi Spare Parts', 'momo_number' => '233241234567',
            'channel' => 'mtn_gh_rec', 'amount' => 150, 'status' => 'processing', 'submitted_at' => now(),
            'invoice_id' => 'inv1', 'callback_token' => 'token-'.($attributes['invoice_id'] ?? 'inv1'), 'request_id' => 'req1', 'otp_prefix' => 'OQDM',
        ]);
    }

    private function hubtelSends(string $code = '0000', string $transaction = 'tx1', array $data = [], string $token = 'token-inv1')
    {
        return $this->postJson("/api/hubtel/callback/{$token}", ['ResponseCode' => $code, 'Message' => '', 'Data' => $data + [
            'RecurringInvoiceId' => 'inv1', 'TransactionId' => $transaction, 'OrderId' => 'o1', 'Amount' => 150.0, 'Charges' => 1.5]]);
    }

    public function test_full_signup_activates_only_after_the_callback(): void
    {
        $this->fakeHubtel(verify: '0000');
        $this->get('/')->assertOk()->assertSee('GHS 150');

        $response = $this->post('/', $this->form);
        $subscription = Subscription::sole();
        $response->assertRedirect("/s/{$subscription->uuid}");
        Http::assertSent(fn ($r) => $r->url() === 'https://hubtel.test/api/proxy/11684/create-invoice'
            && $r['customerMobileNumber'] === '233241234567' && $r['recurringAmount'] == 150 && $r['initialAmount'] == 150
            && now()->lt($r['orderDate']) && $r['paymentInterval'] === 'MONTHLY' && preg_match('#^https://pay\.test/api/hubtel/callback/\w{40}$#', $r['callbackUrl'])
            && $r->hasHeader('Authorization', 'Basic '.base64_encode('id:key')));

        $this->get("/s/{$subscription->uuid}")->assertSee('OQDM');
        $this->post("/s/{$subscription->uuid}", ['otp' => '9514'])->assertRedirect("/s/{$subscription->uuid}");
        Http::assertSent(fn ($r) => str_ends_with($r->url(), 'verify-invoice') && $r['otpCode'] === 'OQDM-9514' && $r['requestId'] === 'req1');
        $this->assertSame('processing', $subscription->refresh()->status);
        $this->get("/s/{$subscription->uuid}")->assertSee('Approve the payment');

        $this->hubtelSends(token: $subscription->callback_token)->assertOk();
        $this->assertSame('active', $subscription->refresh()->status);
        $this->assertTrue($subscription->paid_until->equalTo(now()->addMonthNoOverflow()));
        $this->getJson("/s/{$subscription->uuid}/status")->assertJson(['status' => 'active']);
        $this->get("/s/{$subscription->uuid}")->assertSee('Paid until');
    }

    public function test_bad_input_never_reaches_hubtel(): void
    {
        Http::fake();
        $this->post('/', ['phone' => '12', 'momo_number' => ['x'], 'channel' => 'airtel'])
            ->assertSessionHasErrors(['name', 'phone', 'shop_name', 'momo_number', 'channel']);
        Http::assertNothingSent();
    }

    public function test_missing_keys_and_hubtel_outage_show_a_friendly_error(): void
    {
        Http::fake(['*' => Http::response('Forbidden', 403)]);
        $this->post('/', $this->form)->assertSessionHas('error');
        config(['hubtel.api_key' => null]);
        $this->post('/', $this->form)->assertSessionHas('error', 'Payments are not available yet. Please try again later.');
        $this->assertSame(0, Subscription::count());
    }

    public function test_codes_to_one_number_are_limited(): void
    {
        $this->fakeHubtel();
        foreach (range(1, 4) as $i) {
            $last = $this->post('/', $this->form);
        }
        $last->assertSessionHas('error');
        $this->assertSame(3, Subscription::count());
    }

    public function test_wrong_code_keeps_the_customer_on_the_code_step(): void
    {
        $this->fakeHubtel(verify: '4000');
        $s = $this->subscription(['status' => 'pending']);
        $this->post("/s/{$s->uuid}", ['otp' => '12a4'])->assertSessionHasErrors('otp');
        Http::assertNothingSent();
        $this->post("/s/{$s->uuid}", ['otp' => '1234'])->assertSessionHasErrors('otp');
        $this->assertSame('pending', $s->refresh()->status);
    }

    public function test_paid_shop_cannot_subscribe_twice(): void
    {
        Http::fake();
        $this->subscription(['status' => 'active', 'paid_until' => now()->addDays(5)]);
        $this->post('/', ['shop_name' => 'KOFI spare parts'] + $this->form)->assertSessionHas('error');
        Http::assertNothingSent();
    }

    public function test_callback_with_wrong_token_is_rejected(): void
    {
        $s = $this->subscription();
        $this->hubtelSends(token: 'guess')->assertNotFound();
        $this->subscription(['invoice_id' => 'other', 'shop_name' => 'Other']);
        $this->hubtelSends(token: 'token-other')->assertJson(['status' => 'unknown_invoice']);
        $this->assertSame('processing', $s->refresh()->status);
    }

    public function test_repeated_callback_counts_once(): void
    {
        $s = $this->subscription();
        $this->hubtelSends();
        $until = $s->refresh()->paid_until;
        $this->travel(3)->days();
        $this->hubtelSends()->assertJson(['status' => 'duplicate']);
        $this->assertSame(1, Payment::count());
        $this->assertTrue($until->equalTo($s->refresh()->paid_until));
    }

    public function test_short_payment_does_not_activate(): void
    {
        $s = $this->subscription();
        $this->hubtelSends(data: ['Amount' => 1])->assertJson(['status' => 'amount_too_low']);
        $this->assertSame('processing', $s->refresh()->status);
        $this->assertSame('review', Payment::sole()->status);
    }

    public function test_failed_first_payment_then_late_success(): void
    {
        $s = $this->subscription();
        $this->hubtelSends('2001');
        $this->assertSame('failed', $s->refresh()->status);
        $this->get("/s/{$s->uuid}")->assertSee('did not go through');
        $this->hubtelSends('0000');
        $this->assertSame('active', $s->refresh()->status);
    }

    public function test_renewals_extend_and_failures_mark_past_due(): void
    {
        $s = $this->subscription(['status' => 'active', 'started_at' => now()->subMonth(), 'paid_until' => now()->addDay()]);
        $this->hubtelSends('0000', 'tx2');
        $this->assertTrue($s->refresh()->paid_until->equalTo(now()->addDay()->addMonthNoOverflow()));
        $this->hubtelSends('2001', 'tx3');
        $this->assertSame('past_due', $s->refresh()->status);
    }

    public function test_cancel_callback_and_unknown_invoice(): void
    {
        $s = $this->subscription(['status' => 'active', 'paid_until' => now()->addDays(9)]);
        $this->hubtelSends('0005', '')->assertOk();
        $this->assertSame('cancelled', $s->refresh()->status);
        $this->hubtelSends(data: ['RecurringInvoiceId' => 'nope'])->assertOk()->assertJson(['status' => 'unknown_invoice']);
    }

    public function test_resubscribing_cancels_the_old_invoice(): void
    {
        $this->fakeHubtel();
        $old = $this->subscription(['status' => 'past_due', 'invoice_id' => 'old']);
        $new = $this->subscription(['status' => 'pending']);
        $this->post("/s/{$new->uuid}", ['otp' => '1234']);
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/11684/cancel-invoice/old'));
        $this->assertSame('cancelled', $old->refresh()->status);
        $this->assertSame('processing', $new->refresh()->status);
    }

    public function test_admin_needs_the_password_and_can_cancel(): void
    {
        $this->fakeHubtel();
        $s = $this->subscription(['status' => 'active', 'paid_until' => now()->addDays(9)]);
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->post("/admin/subscriptions/{$s->uuid}/cancel")->assertRedirect('/admin/login');
        $this->post('/admin/login', ['password' => 'no'])->assertSessionHasErrors('password');
        $this->post('/admin/login', ['password' => 'letmein'])->assertRedirect('/admin');
        $this->get('/admin?q=024123')->assertOk()->assertSee('Kofi Spare Parts');
        $this->post("/admin/subscriptions/{$s->uuid}/cancel")->assertSessionHas('success');
        $this->assertSame('cancelled', $s->refresh()->status);
    }

    public function test_admin_cancel_reports_a_hubtel_refusal(): void
    {
        $this->fakeHubtel(cancel: '4103');
        $s = $this->subscription(['status' => 'active', 'paid_until' => now()->addDays(9)]);
        $this->withSession(['admin' => hash('sha256', 'letmein')])
            ->post("/admin/subscriptions/{$s->uuid}/cancel")->assertSessionHas('error');
        $this->assertSame('active', $s->refresh()->status);
    }

    public function test_admin_filters_by_date_and_exports_the_same_list(): void
    {
        $this->travelTo('2026-12-31 10:00:00');
        $this->get('/admin/export')->assertRedirect('/admin/login');
        $this->withSession(['admin' => hash('sha256', 'letmein')]);

        foreach (['Late Nov Shop' => '2026-11-30 23:59:59', 'Early Dec Shop' => '2026-12-01 00:00:00', 'Today Shop' => '2026-12-31 00:00:00'] as $shop => $date) {
            $s = $this->subscription(['shop_name' => $shop, 'invoice_id' => $shop, 'status' => 'active', 'paid_until' => '2027-01-31', 'created_at' => $date]);
            $s->payments()->create(['transaction_id' => $shop, 'amount' => 150, 'status' => 'success', 'payload' => [], 'created_at' => $date]);
            $s->payments()->create(['transaction_id' => "{$shop} failed", 'amount' => 150, 'status' => 'failed', 'payload' => [], 'created_at' => $date]);
        }

        $cases = [
            '' => [['Today Shop', 'Early Dec Shop', 'Late Nov Shop'], '300.00'],
            'period=today' => [['Today Shop'], '150.00'],
            'period=yesterday' => [[], '0.00'],
            'period=2026-12' => [['Today Shop', 'Early Dec Shop'], '300.00'],
            'period=2026-11' => [['Late Nov Shop'], '150.00'],
            'period=dates&from=2026-11-30&to=2026-12-01' => [['Early Dec Shop', 'Late Nov Shop'], '300.00'],
            'period=dates&from=2026-12-01&to=2026-11-30' => [['Early Dec Shop', 'Late Nov Shop'], '300.00'],
            'period=dates&from=2026-12-02' => [['Today Shop'], '150.00'],
            'period=dates&to=2026-11-30' => [['Late Nov Shop'], '150.00'],
            'period=dates&from=2026-02-31&to=junk' => [['Today Shop', 'Early Dec Shop', 'Late Nov Shop'], '300.00'],
            'period=2026-12&q=early' => [['Early Dec Shop'], '300.00'],
            'show=ended&period=2026-12' => [[], '300.00'],
        ];

        foreach ($cases as $query => [$shops, $collected]) {
            $page = $this->get("/admin?{$query}")->assertOk()->assertSee("GHS {$collected}</strong>", false);
            $this->assertSame($shops, $page->viewData('subscriptions')->pluck('shop_name')->all(), $query);
            $rows = array_slice(explode("\n", trim($this->get("/admin/export?{$query}")->assertOk()->streamedContent())), 1);
            $this->assertSame($shops, array_map(fn ($row) => str_getcsv($row, escape: '')[0], $rows), $query);
        }

        $this->get('/admin')->assertSee('GHS 150.00<small>a month', false);
    }

    public function test_export_shows_totals_and_defuses_formulas(): void
    {
        $s = $this->subscription(['shop_name' => '=HYPERLINK("http://x","Kofi, Sons")', 'status' => 'active', 'paid_until' => now()->addMonth()]);
        $s->payments()->create(['transaction_id' => 'a', 'amount' => 150, 'status' => 'success', 'payload' => []]);
        $s->payments()->create(['transaction_id' => 'b', 'amount' => 150, 'status' => 'success', 'payload' => []]);

        $csv = $this->withSession(['admin' => hash('sha256', 'letmein')])->get('/admin/export')->assertDownload()->streamedContent();
        $row = str_getcsv(explode("\n", $csv)[1], escape: '');
        $this->assertSame("'=HYPERLINK(\"http://x\",\"Kofi, Sons\")", $row[0]);
        $this->assertSame(['024 123 4567', '024 123 4567', 'MTN MoMo', 'Active', '150.00', '300.00'], array_slice($row, 2, 6));
    }
}
