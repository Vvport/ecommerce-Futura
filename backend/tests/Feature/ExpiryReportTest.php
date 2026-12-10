<?php

namespace Tests\Feature;

use App\Alerts\ExpiryReport;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExpiryReportTest extends TestCase
{
    use RefreshDatabase;

    private const HOOK = 'https://discord.test/api/webhooks/1/abc';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2027-01-10 12:00', ExpiryReport::TZ));
        config([
            'monitorly.discord_webhook_url' => self::HOOK,
            'monitorly.expiry_milestones' => '30,15,7',
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.teste.com',
            'mail.mailers.smtp.transport' => 'array',
            'mail.from.address' => 'monitorly@futura.test',
        ]);
        Http::fake([self::HOOK => Http::response(['id' => '1'], 200)]);

        foreach ([['sup@futura.test', true], ['dev@futura.test', true], ['inativo@futura.test', false]] as [$email, $active]) {
            $u = User::create(['name' => $email, 'email' => $email, 'password' => 'senha12345', 'role' => 'support', 'active' => $active]);
            DB::table('alert_subscriptions')->insert(['user_id' => $u->id, 'type' => 'ssl_expiring']);
        }

        $days = ['CLI-A' => 20, 'CLI-B' => 5, 'CLI-C' => -1, 'CLI-D' => 100];
        foreach ($days as $ext => $d) {
            $cid = DB::table('clients')->insertGetId(['external_id' => $ext, 'name' => "Cliente $ext"]);
            DB::table('stores')->insert([
                'client_id' => $cid, 'name' => "Loja $ext", 'url' => 'https://'.strtolower($ext).'.com.br',
                'ssl_valid_to' => now()->addDays($d), 'ssl_issuer' => "Let's Encrypt",
                'domain_expires_at' => now()->addDays(10), // domínio não entra no aviso
            ]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function emails(): array
    {
        return iterator_to_array(app('mailer')->getSymfonyTransport()->messages());
    }

    public function test_marcos(): void
    {
        $this->assertSame([30, 15, 7, 0], ExpiryReport::milestones());
        $this->assertNull(ExpiryReport::milestoneFor(31));
        $this->assertSame(30, ExpiryReport::milestoneFor(30));
        $this->assertSame(15, ExpiryReport::milestoneFor(14));
        $this->assertSame(7, ExpiryReport::milestoneFor(7));
        $this->assertSame(7, ExpiryReport::milestoneFor(0));
        $this->assertSame(0, ExpiryReport::milestoneFor(-3));
    }

    public function test_manda_uma_mensagem_so_com_pdf_e_nao_repete(): void
    {
        $this->artisan('monitorly:expiry-report')->assertSuccessful();

        // Discord: UMA mensagem com o PDF anexado
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->url() === self::HOOK && $r->isMultipart()
            && collect($r->data())->contains(fn ($p) => $p['name'] === 'files[0]' && str_starts_with($p['contents'], '%PDF')));

        // E-mail: UM e-mail, com os ativos em cópia oculta e o PDF anexado
        $mails = $this->emails();
        $this->assertCount(1, $mails);
        $msg = $mails[0]->getOriginalMessage();
        $this->assertEqualsCanonicalizing(['sup@futura.test', 'dev@futura.test'], array_map(fn ($a) => $a->getAddress(), $msg->getBcc()));
        $this->assertCount(1, $msg->getAttachments());
        $this->assertSame('application/pdf', $msg->getAttachments()[0]->getContentType());

        // 3 SSL (A, B, C; D está longe). Domínio não entra.
        $this->assertSame(3, DB::table('expiry_notices')->count());
        $this->assertSame(3, DB::table('expiry_notices')->where('kind', 'ssl')->count());

        // no dia seguinte não tem marco novo: não manda nada
        Carbon::setTestNow(now()->addDay());
        $this->artisan('monitorly:expiry-report')->assertSuccessful();
        Http::assertSentCount(1);
        $this->assertCount(1, $this->emails());

        // 5 dias depois: A cai de 19 para 14 dias (marco 15) e B vence -> manda de novo, uma vez
        Carbon::setTestNow(now()->addDays(5));
        $this->artisan('monitorly:expiry-report')->assertSuccessful();
        Http::assertSentCount(2);
        $this->assertCount(2, $this->emails());
    }

    public function test_pdf_tem_o_id_de_todos_os_clientes(): void
    {
        $report = new ExpiryReport;
        $data = $report->collect();
        $this->assertSame(['CLI-C', 'CLI-B', 'CLI-A'], array_map(fn ($r) => $r->client_external_id, $data['ssl']));
        $this->assertSame(3, ExpiryReport::countNew($data));
        $this->assertSame(['ssl'], array_keys($data));

        $html = view('reports.expiry', ['ssl' => $data['ssl'], 'generatedAt' => now(), 'milestones' => [30, 15, 7]])->render();
        foreach (['CLI-A', 'CLI-B', 'CLI-C', 'VENCEU há 1 dia(s)'] as $txt) {
            $this->assertStringContainsString($txt, $html);
        }
        foreach (['CLI-D', 'Domínio', 'IDs dos clientes'] as $txt) {
            $this->assertStringNotContainsString($txt, $html);
        }
        $this->assertStringStartsWith('%PDF', $report->pdf($data));
    }

    public function test_renovou_o_certificado_comeca_de_novo(): void
    {
        $this->artisan('monitorly:expiry-report');
        DB::table('stores')->where('name', 'Loja CLI-C')->update(['ssl_valid_to' => now()->addDays(365)]);
        $data = (new ExpiryReport)->collect();
        $this->assertNotContains('CLI-C', array_map(fn ($r) => $r->client_external_id, $data['ssl']));
        $this->assertSame(0, ExpiryReport::countNew($data));
    }

    public function test_se_todos_os_canais_falham_tenta_de_novo_depois(): void
    {
        config(['monitorly.discord_webhook_url' => null, 'mail.default' => 'log']);
        $r = (new ExpiryReport)->run();
        $this->assertFalse($r['sent']);
        $this->assertSame(0, DB::table('expiry_notices')->count());

        $broken = 'https://discord.test/api/webhooks/2/quebrado';
        Http::fake([$broken => Http::response('erro', 500)]);
        config(['monitorly.discord_webhook_url' => $broken]);
        $r = (new ExpiryReport)->run();
        $this->assertFalse($r['sent']);
        $this->assertStringContainsString('Discord respondeu 500', $r['error']);
        $this->assertSame(0, DB::table('expiry_notices')->count());
    }
}
