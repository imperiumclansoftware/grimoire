<?php

declare(strict_types=1);

namespace App\Catalog;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Accès aux exports quotidiens de Scryfall (aucun appel carte par carte : c'est la méthode qu'ils recommandent). */
final readonly class ScryfallBulkClient
{
    private const array HEADERS = ['User-Agent' => 'Grimoire/1.0', 'Accept' => 'application/json'];
    private const string DOWNLOAD_HOST = 'data.scryfall.io';

    public function __construct(private HttpClientInterface $httpClient)
    {
    }

    /** @return array<string, array{version: string, url: string}> */
    public function index(): array
    {
        $data = $this->httpClient->request('GET', 'https://api.scryfall.com/bulk-data', ['headers' => self::HEADERS])->toArray();
        $index = [];
        foreach (\is_array($data['data'] ?? null) ? $data['data'] : [] as $bulk) {
            if (!\is_array($bulk)) {
                continue;
            }
            $type = $bulk['type'] ?? null;
            $version = $bulk['updated_at'] ?? null;
            $url = $bulk['jsonl_download_uri'] ?? null;
            if (\is_string($type) && \is_string($version) && \is_string($url)) {
                $index[$type] = ['version' => $version, 'url' => $url];
            }
        }

        return $index;
    }

    /** Télécharge en flux vers un fichier temporaire, à supprimer par l'appelant. */
    public function download(string $url): string
    {
        // L'URL vient d'une réponse distante : on n'accepte que l'hôte attendu (pas de SSRF).
        if ('https' !== parse_url($url, \PHP_URL_SCHEME) || self::DOWNLOAD_HOST !== parse_url($url, \PHP_URL_HOST)) {
            throw new \RuntimeException('Adresse de téléchargement Scryfall inattendue.');
        }
        $path = tempnam(sys_get_temp_dir(), 'grimoire');
        if (false === $path || false === $file = fopen($path, 'w')) {
            throw new \RuntimeException('Création du fichier temporaire impossible.');
        }
        $response = $this->httpClient->request('GET', $url, ['headers' => self::HEADERS, 'max_redirects' => 0, 'timeout' => 60]);
        foreach ($this->httpClient->stream($response) as $chunk) {
            fwrite($file, $chunk->getContent());
        }
        fclose($file);

        return $path;
    }
}
