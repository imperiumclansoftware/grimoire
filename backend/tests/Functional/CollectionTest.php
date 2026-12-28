<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Catalog\PriceHistory;
use App\EventSubscriber\CsrfDoubleSubmitSubscriber;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class CollectionTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAs($this->user('alice'));
    }

    public function testIdenticalLotsMergeAndValueIsComputed(): void
    {
        $bolt = ['printId' => $this->printId('Lightning Bolt'), 'quantity' => 2];
        $this->call('POST', '/api/collection', $bolt, 204);
        $this->call('POST', '/api/collection', $bolt, 204);
        $this->call('POST', '/api/collection', ['finish' => 'foil', 'quantity' => 1] + $bolt, 204);

        $page = $this->call('GET', '/api/collection?sort=price');
        self::assertSame(2, self::at($page, 'total'));
        self::assertSame(5, self::at($page, 'cards'));
        self::assertEqualsWithDelta(4 * 1.5 + 4.0, self::at($page, 'value'), 0.001);
        self::assertSame('foil', self::at($page, 'items.0.finish'));

        // Rendre le lot foil identique à l'autre les fusionne.
        $id = self::at($page, 'items.0.id');
        self::assertIsString($id);
        $this->call('PUT', '/api/collection/'.$id, ['quantity' => 3] + $bolt, 204);
        $page = $this->call('GET', '/api/collection');
        self::assertSame(1, self::at($page, 'total'));
        self::assertSame(7, self::at($page, 'cards'));
    }

    public function testDeletingALocationKeepsItsCards(): void
    {
        $bolt = ['printId' => $this->printId('Lightning Bolt')];
        $box = self::at($this->call('POST', '/api/collection/locations', ['name' => 'Boîte', 'kind' => 'box'], 201), 'id');
        $this->call('POST', '/api/collection/locations', ['name' => 'Boîte'], 409);
        self::assertIsString($box);
        $this->em->clear();
        $this->resetManager();
        $this->call('POST', '/api/collection', $bolt, 204);
        $this->call('POST', '/api/collection', $bolt + ['locationId' => $box, 'quantity' => 4], 204);
        $this->call('DELETE', '/api/collection/locations/'.$box, [], 204);

        $page = $this->call('GET', '/api/collection?location=none');
        self::assertSame(5, self::at($page, 'items.0.quantity'));
    }

    public function testDailySnapshotFeedsHistory(): void
    {
        $this->call('POST', '/api/collection', ['printId' => $this->printId('Lightning Bolt'), 'quantity' => 2], 204);
        $history = self::getContainer()->get(PriceHistory::class);
        self::assertInstanceOf(PriceHistory::class, $history);
        $history->snapshot();
        $history->snapshot(); // relançable le même jour

        $stats = $this->call('GET', '/api/collection/stats');
        self::assertCount(1, (array) self::at($stats, 'history'));
        self::assertEqualsWithDelta(3.0, self::at($stats, 'history.0.value'), 0.001);
        self::assertCount(1, (array) self::at($this->call('GET', '/api/prints/'.$this->printId('Lightning Bolt').'/history'), 'items'));
        self::assertSame(1, $this->db->fetchOne('SELECT COUNT(*) FROM price_point'));
    }

    public function testCsvRoundTrip(): void
    {
        $report = $this->upload("Count;Name;Edition;Foil;Language;Condition;Binder Name\n3;Foudre;2X2;foil;French;Near Mint;Rouge\n1;\"Atraxa, Praetors' Voice\";;;;LP;\n2;Carte inventée;;;;;\n");
        self::assertSame(4, self::at($report, 'imported'));
        self::assertSame([['line' => 4, 'name' => 'Carte inventée']], self::at($report, 'unknown'));

        $this->client->request('GET', '/api/collection/export');
        $csv = $this->client->getInternalResponse()->getContent();
        self::assertStringContainsString('3,"Lightning Bolt",2x2', $csv);
        self::assertStringContainsString('foil,fr,NM,', $csv);

        // Réimporter son propre export double exactement les quantités : aucune perte d'information.
        self::assertSame(0, self::at($this->upload($csv), 'unknownCount'));
        $page = $this->call('GET', '/api/collection');
        self::assertSame(2, self::at($page, 'total'));
        self::assertSame(8, self::at($page, 'cards'));
    }

    public function testUnreadableCsvIsExplained(): void
    {
        $error = self::at($this->upload("foo,bar\n1,2\n", 422), 'error');
        self::assertIsString($error);
        self::assertStringContainsString('Colonnes non reconnues', $error);
    }

    /** @return array<mixed> */
    private function upload(string $csv, int $expect = 200): array
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        self::assertIsString($path);
        file_put_contents($path, $csv);
        $this->em->clear();
        $this->client->getCookieJar()->set(new Cookie(CsrfDoubleSubmitSubscriber::COOKIE, 'tok'));
        $this->client->request('POST', '/api/collection/import', files: ['file' => new UploadedFile($path, 'collection.csv', 'text/csv', test: true)], server: ['HTTP_X_XSRF_TOKEN' => 'tok']);
        self::assertResponseStatusCodeSame($expect);
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($data) ? $data : [];
    }

    /** Une violation d'unicité ferme l'EntityManager ; en production chaque requête en reçoit un neuf. */
    private function resetManager(): void
    {
        $doctrine = self::getContainer()->get('doctrine');
        \assert($doctrine instanceof \Doctrine\Persistence\ManagerRegistry);
        $doctrine->resetManager();
    }
}
