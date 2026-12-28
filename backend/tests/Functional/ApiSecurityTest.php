<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\EventSubscriber\CsrfDoubleSubmitSubscriber;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\BrowserKit\Cookie;

final class ApiSecurityTest extends ApiTestCase
{
    public function testSecurityHeadersAndCsrfCookie(): void
    {
        $this->client->request('GET', '/api/health');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertResponseHeaderSame('X-Frame-Options', 'DENY');
        self::assertResponseHasHeader('Content-Security-Policy');
        self::assertResponseHasCookie(CsrfDoubleSubmitSubscriber::COOKIE);
    }

    #[DataProvider('protectedRoutes')]
    public function testApiRequiresAuthentication(string $uri): void
    {
        $this->client->request('GET', $uri);

        self::assertResponseStatusCodeSame(401);
    }

    /** @return iterable<array{string}> */
    public static function protectedRoutes(): iterable
    {
        foreach (['/api/cards', '/api/sets', '/api/collection', '/api/collection/export', '/api/decks', '/api/members', '/api/admin/users'] as $uri) {
            yield $uri => [$uri];
        }
    }

    public function testUnsafeRequestWithoutCsrfHeaderIsRejected(): void
    {
        $this->client->jsonRequest('POST', '/api/login', ['email' => 'a@example.test', 'password' => 'x']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testLoginWithBadCredentialsReturnsGeneric401(): void
    {
        $this->client->getCookieJar()->set(new Cookie(CsrfDoubleSubmitSubscriber::COOKIE, 'tok'));
        $this->call('POST', '/api/login', ['email' => 'unknown@example.test', 'password' => 'x'], 401);
    }

    public function testMembersCannotTouchEachOthersData(): void
    {
        $owner = $this->user('owner');
        $this->loginAs($owner);
        $this->call('POST', '/api/collection', ['printId' => $this->printId('Lightning Bolt')], 204);
        $location = self::at($this->call('POST', '/api/collection/locations', ['name' => 'Classeur'], 201), 'id');
        $item = self::at($this->call('GET', '/api/collection'), 'items.0.id');
        $deck = self::at($this->call('POST', '/api/decks', ['name' => 'Secret'], 201), 'id');
        self::assertIsString($location);
        self::assertIsString($item);
        self::assertIsString($deck);

        $this->loginAs($this->user('intruder'));
        $lot = ['printId' => $this->printId('Lightning Bolt')];
        $this->call('PUT', '/api/collection/'.$item, $lot, 403);
        $this->call('DELETE', '/api/collection/'.$item, [], 403);
        $this->call('DELETE', '/api/collection/locations/'.$location, [], 403);
        $this->call('POST', '/api/collection', $lot + ['locationId' => $location], 422);
        foreach ([['GET', ''], ['DELETE', ''], ['GET', '/export'], ['POST', '/duplicate']] as [$method, $suffix]) {
            $this->call($method, '/api/decks/'.$deck.$suffix, [], 403);
        }
        $this->call('GET', '/api/members/'.$owner->getId().'/collection', [], 403);
        self::assertSame([], self::at($this->call('GET', '/api/collection'), 'items'));
    }

    public function testSharingIsReadOnlyAndHidesLocations(): void
    {
        $owner = $this->user('owner');
        $this->loginAs($owner);
        $this->call('PUT', '/api/me', ['displayName' => 'owner', 'collectionShared' => true]);
        $location = self::at($this->call('POST', '/api/collection/locations', ['name' => 'Coffre de la chambre'], 201), 'id');
        $this->call('POST', '/api/collection', ['printId' => $this->printId('Black Lotus'), 'locationId' => $location], 204);
        $deck = self::at($this->call('POST', '/api/decks', ['name' => 'Public', 'shared' => true], 201), 'id');
        self::assertIsString($deck);

        $this->loginAs($this->user('reader'));
        $page = $this->call('GET', '/api/members/'.$owner->getId().'/collection');
        self::assertSame('Black Lotus', self::at($page, 'items.0.card.name'));
        self::assertNull(self::at($page, 'items.0.locationName'));
        self::assertStringNotContainsString('owner@example.test', (string) json_encode($this->call('GET', '/api/members')));
        self::assertFalse(self::at($this->call('GET', '/api/decks/'.$deck), 'editable'));
        $this->call('PUT', '/api/decks/'.$deck, ['name' => 'Piraté'], 403);
        $this->call('PUT', '/api/decks/'.$deck.'/cards', ['cardId' => $this->cardId('Sol Ring'), 'quantity' => 1], 403);
        $this->call('POST', '/api/decks/'.$deck.'/duplicate', [], 201);
    }

    public function testOnlyAdminsManageAccounts(): void
    {
        $this->loginAs($this->user('member'));
        $this->call('GET', '/api/admin/users', [], 403);
        $this->call('POST', '/api/admin/users', ['email' => 'x@example.test', 'displayName' => 'xx', 'admin' => true], 403);

        $admin = $this->user('boss', admin: true);
        $this->loginAs($admin);
        $created = $this->call('POST', '/api/admin/users', ['email' => 'New@example.test', 'displayName' => 'Nouveau'], 201);
        $password = self::at($created, 'temporaryPassword');
        $this->call('POST', '/api/admin/users', ['email' => 'new@example.test', 'displayName' => 'Autre'], 409);
        self::assertSame(1, $this->db->fetchOne("SELECT COUNT(*) FROM app_user WHERE email = 'new@example.test' AND password NOT LIKE ?", ['%'.(\is_string($password) ? $password : '').'%']));
        $me = self::at($this->call('POST', '/api/login', ['email' => 'new@example.test', 'password' => $password]), 'roles');
        self::assertSame(['ROLE_USER'], $me);
    }
}
