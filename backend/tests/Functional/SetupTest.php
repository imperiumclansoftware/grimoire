<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\EventSubscriber\CsrfDoubleSubmitSubscriber;
use App\Setup\SetupCode;
use Symfony\Component\BrowserKit\Cookie;

final class SetupTest extends ApiTestCase
{
    private const string PASSWORD = 'Grimoire-Install-2026!';

    public function testFirstAdminIsCreatedOnceWithTheCode(): void
    {
        $setup = self::getContainer()->get(SetupCode::class);
        \assert($setup instanceof SetupCode);
        $code = $setup->generate();
        $this->client->getCookieJar()->set(new Cookie(CsrfDoubleSubmitSubscriber::COOKIE, 'tok'));
        $form = ['code' => $code, 'email' => 'Chef@Example.test', 'displayName' => 'Chef', 'password' => self::PASSWORD];

        self::assertTrue(self::at($this->call('GET', '/api/setup'), 'pending'));
        self::assertSame('Code d’installation incorrect : relisez-le dans les journaux du serveur.', self::at($this->call('POST', '/api/setup', ['code' => 'AAAA-BBBB-CCCC-DDDD'] + $form, 409), 'error'));
        $this->call('POST', '/api/setup', ['password' => 'court'] + $form, 422);

        // Minuscules et sans tirets : accepté.
        $this->call('POST', '/api/setup', ['code' => strtolower(str_replace('-', '', $code))] + $form, 201);
        $me = $this->call('GET', '/api/me');
        self::assertSame(['chef@example.test', 'Chef'], [self::at($me, 'email'), self::at($me, 'displayName')]);
        $roles = self::at($me, 'roles');
        self::assertIsArray($roles);
        self::assertContains('ROLE_ADMIN', $roles);

        // Ensuite : fermé, même avec un nouveau code.
        self::assertFalse(self::at($this->call('GET', '/api/setup'), 'pending'));
        $this->call('POST', '/api/setup', ['code' => $setup->generate(), 'email' => 'autre@example.test'] + $form, 409);
        self::assertEquals(1, $this->db->fetchOne('SELECT count(*) FROM app_user'));
    }

    public function testClosedWhenAnAccountExists(): void
    {
        $this->user('alice');
        self::assertFalse(self::at($this->call('GET', '/api/setup'), 'pending'));
    }
}
