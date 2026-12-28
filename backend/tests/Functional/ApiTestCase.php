<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Catalog\CatalogImporter;
use App\Entity\User;
use App\EventSubscriber\CsrfDoubleSubmitSubscriber;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;

/** Base PostgreSQL réelle (migrations appliquées dans tests/bootstrap.php) et mini-catalogue de 8 cartes. */
abstract class ApiTestCase extends WebTestCase
{
    protected KernelBrowser $client;
    protected EntityManagerInterface $em;
    protected Connection $db;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        \assert($em instanceof EntityManagerInterface);
        $this->em = $em;
        $this->db = $em->getConnection();
        $this->db->executeStatement('TRUNCATE app_user, card, card_print, storage_location, collection_item, deck, deck_card, price_point, collection_value, catalog_sync CASCADE');

        $importer = self::getContainer()->get(CatalogImporter::class);
        \assert($importer instanceof CatalogImporter);
        $noop = static function (int $n): void {};
        $importer->importDefault(__DIR__.'/../fixtures/default_cards.jsonl', $noop);
        $importer->importFrench(__DIR__.'/../fixtures/all_cards.jsonl', $noop);
        $importer->refreshDefaults();
    }

    protected function user(string $name, bool $admin = false): User
    {
        $user = new User($name.'@example.test', $name);
        $user->setRoles($admin ? ['ROLE_ADMIN'] : []);
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    protected function loginAs(User $user): void
    {
        $this->client->loginUser($user);
        $this->client->getCookieJar()->set(new Cookie(CsrfDoubleSubmitSubscriber::COOKIE, 'tok'));
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<mixed>
     */
    protected function call(string $method, string $uri, array $body = [], int $expect = 200): array
    {
        $this->em->clear();
        $this->client->jsonRequest($method, $uri, $body, ['HTTP_X_XSRF_TOKEN' => 'tok']);
        self::assertResponseStatusCodeSame($expect);
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($data) ? $data : [];
    }

    /** Lit une valeur imbriquée : « items.0.name ». */
    protected static function at(mixed $data, string $path): mixed
    {
        foreach (explode('.', $path) as $key) {
            self::assertIsArray($data, "Chemin « $path » absent");
            self::assertArrayHasKey($key, $data);
            $data = $data[$key];
        }

        return $data;
    }

    protected function cardId(string $name): string
    {
        $id = $this->db->fetchOne('SELECT id FROM card WHERE name = ?', [$name]);
        self::assertIsString($id);

        return $id;
    }

    protected function printId(string $name): string
    {
        $id = $this->db->fetchOne('SELECT p.id FROM card_print p JOIN card c ON c.id = p.card_id WHERE c.name = ?', [$name]);
        self::assertIsString($id);

        return $id;
    }
}
