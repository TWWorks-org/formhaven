<?php

namespace Tests\Feature;

use App\Http\Middleware\TrustCloudflare;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Behind Cloudflare the app must read the visitor's real address from
 * CF-Connecting-IP and ignore client-supplied X-Forwarded-For chains.
 */
class ClientIpTest extends TestCase
{
    use RefreshDatabase;

    private const CLOUDFLARE = '162.158.1.1';

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->get('/_test/ip', fn (Request $request) => response($request->ip().'|'.$request->getHost()))->middleware('throttle:2,1');
    }

    private function viaCloudflare(?string $visitor, ?string $forged = null, array $headers = [])
    {
        $server = ['REMOTE_ADDR' => self::CLOUDFLARE];
        if ($visitor !== null) {
            $server['HTTP_'.str_replace('-', '_', mb_strtoupper(TrustCloudflare::HEADER))] = $visitor;
        }
        if ($forged !== null) {
            $server['HTTP_X_FORWARDED_FOR'] = $forged;
        }
        foreach ($headers as $name => $value) {
            $server['HTTP_'.str_replace('-', '_', mb_strtoupper($name))] = $value;
        }

        return $this->get('/_test/ip', $server);
    }

    private function host(): string
    {
        return parse_url(config('app.url'), PHP_URL_HOST);
    }

    public function test_the_app_sees_the_address_cloudflare_saw(): void
    {
        $this->viaCloudflare('203.0.113.7')->assertOk()->assertSeeText('203.0.113.7|'.$this->host());
        $this->viaCloudflare('2001:db8::42')->assertOk()->assertSeeText('2001:db8::42|');
    }

    public function test_the_app_sees_the_address_bunny_sent_in_x_real_ip(): void
    {
        $this->withServerVariables([
            'REMOTE_ADDR' => '89.187.188.227',
            'HTTP_X_REAL_IP' => '198.51.100.42',
            'HTTP_X_FORWARDED_FOR' => '6.6.6.6',
        ])->get('/_test/ip')->assertOk()->assertSeeText('198.51.100.42|'.$this->host());

        $this->withServerVariables([
            'REMOTE_ADDR' => '89.187.188.227',
            'HTTP_X_REAL_IP' => '2001:db8::99',
        ])->get('/_test/ip')->assertOk()->assertSeeText('2001:db8::99|');
    }

    public function test_a_forged_forwarded_for_header_is_ignored(): void
    {
        $this->viaCloudflare('203.0.113.8', forged: '6.6.6.6')
            ->assertSeeText('203.0.113.8|')
            ->assertDontSeeText('6.6.6.6');

        // Even without CF-Connecting-IP, a spoofed X-Forwarded-For is never trusted.
        $this->viaCloudflare(null, forged: '162.158.9.9, 10.0.0.1')
            ->assertSeeText(self::CLOUDFLARE.'|')
            ->assertDontSeeText('162.158.9.9')
            ->assertDontSeeText('10.0.0.1');
    }

    public function test_a_malformed_header_leaves_remote_addr_unchanged(): void
    {
        $this->viaCloudflare('not-an-address')->assertOk()->assertSeeText(self::CLOUDFLARE.'|');
    }

    public function test_forwarded_host_and_proto_headers_are_ignored(): void
    {
        $this->viaCloudflare('203.0.113.10', headers: ['X-Forwarded-Host' => 'evil.example', 'X-Forwarded-Proto' => 'http'])
            ->assertSeeText('203.0.113.10|'.$this->host())
            ->assertDontSeeText('evil.example');
    }

    public function test_rate_limits_count_each_visitor_on_its_own(): void
    {
        $this->viaCloudflare('203.0.113.20')->assertOk();
        $this->viaCloudflare('203.0.113.20')->assertOk();
        $this->viaCloudflare('203.0.113.20')->assertStatus(429);
        // A forged X-Forwarded-For header does not buy a fresh count.
        $this->viaCloudflare('203.0.113.20', forged: '6.6.6.'.random_int(1, 254))->assertStatus(429);

        // Other visitors behind the same Cloudflare address are not held by the first one.
        $this->viaCloudflare('203.0.113.21')->assertOk();
        $this->viaCloudflare('198.51.100.5')->assertOk();
    }

    public function test_session_rows_hold_no_ip_address(): void
    {
        config(['session.driver' => 'database']);

        $this->withServerVariables([
            'REMOTE_ADDR' => self::CLOUDFLARE,
            'HTTP_CF_CONNECTING_IP' => '203.0.113.30',
            'HTTP_USER_AGENT' => 'TestBrowser/1.0',
        ])
            ->get('/login')
            ->assertOk();

        $row = DB::table('sessions')->sole();
        $this->assertNull($row->ip_address);
        $this->assertSame('TestBrowser/1.0', $row->user_agent);
    }

    public function test_api_routes_do_not_send_wildcard_cors_headers(): void
    {
        $this->getJson('/api', ['Origin' => 'https://evil.example'])
            ->assertOk()
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }
}
