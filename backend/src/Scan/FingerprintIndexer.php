<?php

declare(strict_types=1);

namespace App\Scan;

use App\Support\Row;
use Doctrine\DBAL\Connection;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Calcule les empreintes manquantes à partir des vignettes Scryfall (8 Ko chacune). Interruptible et reprenable. */
final readonly class FingerprintIndexer
{
    private const int BATCH = 400;
    private const int CONCURRENCY = 8;
    private const string IMAGE_HOST = 'https://cards.scryfall.io/';

    public function __construct(private Connection $db, private HttpClientInterface $httpClient)
    {
    }

    /** @param callable(int): void $progress */
    public function run(callable $progress): int
    {
        // Image retirée, ou reconnue depuis comme visuel de remplacement : son empreinte fausserait la reconnaissance.
        $this->db->executeStatement('DELETE FROM card_fingerprint f USING card_print p WHERE p.id = f.print_id AND p.image IS NULL');
        $client = $this->httpClient->withOptions(['headers' => ['User-Agent' => 'Grimoire/1.0'], 'timeout' => 20, 'max_redirects' => 0]);
        $done = 0;
        $cursor = '00000000-0000-0000-0000-000000000000';
        do {
            // Le « ?horodatage » de l'URL change quand Scryfall remplace l'image : l'empreinte est alors refaite.
            $rows = Row::all($this->db->fetchAllAssociative(
                'SELECT p.id, p.image FROM card_print p LEFT JOIN card_fingerprint f ON f.print_id = p.id
                 WHERE p.image IS NOT NULL AND p.image IS DISTINCT FROM f.image AND p.id > ? ORDER BY p.id LIMIT '.self::BATCH, [$cursor]));
            $results = [];
            foreach (array_chunk($rows, self::CONCURRENCY) as $chunk) {
                $responses = [];
                foreach ($chunk as $row) {
                    $url = str_replace('/grid/', '/thumb/', $row->str('image'));
                    if (str_starts_with($url, self::IMAGE_HOST)) {
                        $responses[] = [$row, $client->request('GET', $url)];
                    }
                }
                foreach ($responses as [$row, $response]) {
                    try {
                        $hash = Fingerprint::fromImage($response->getContent());
                    } catch (ExceptionInterface) {
                        continue; // réessayé au prochain passage
                    }
                    if (null !== $hash) {
                        $results[] = ['print_id' => $row->str('id'), 'image' => $row->str('image'), 'hash' => $hash];
                    }
                }
            }
            if ([] !== $results) {
                $this->db->executeStatement(
                    'INSERT INTO card_fingerprint (print_id, image, hash)
                     SELECT print_id, image, CAST(hash AS bit(512)) FROM jsonb_to_recordset(CAST(? AS jsonb)) AS r(print_id uuid, image text, hash text)
                     ON CONFLICT (print_id) DO UPDATE SET image = EXCLUDED.image, hash = EXCLUDED.hash',
                    [json_encode($results, \JSON_THROW_ON_ERROR)],
                );
            }
            $done += \count($results);
            $progress($done);
            $last = end($rows);
            $cursor = false === $last ? $cursor : $last->str('id');
        } while (self::BATCH === \count($rows));

        return $done;
    }
}
