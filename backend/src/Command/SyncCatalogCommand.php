<?php

declare(strict_types=1);

namespace App\Command;

use App\Catalog\CatalogImporter;
use App\Catalog\PriceHistory;
use App\Catalog\ScryfallBulkClient;
use App\Scan\FingerprintIndexer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:catalog:sync', description: 'Met à jour cartes, prix et traductions depuis Scryfall, puis relève la valeur des collections.')]
final class SyncCatalogCommand extends Command
{
    /** Les traductions bougent peu et pèsent 220 Mo : une fois par semaine suffit. */
    private const int FRENCH_INTERVAL_DAYS = 7;

    public function __construct(
        private readonly ScryfallBulkClient $client,
        private readonly CatalogImporter $importer,
        private readonly PriceHistory $history,
        private readonly FingerprintIndexer $indexer,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('force', null, InputOption::VALUE_NONE, 'Réimporte tout, même si rien n\'a changé')
            ->addOption('no-scan', null, InputOption::VALUE_NONE, 'Ne calcule pas les empreintes visuelles du scan')
            ->addOption('default-file', null, InputOption::VALUE_REQUIRED, 'Export default_cards déjà téléchargé')
            ->addOption('all-file', null, InputOption::VALUE_REQUIRED, 'Export all_cards déjà téléchargé');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $index = $this->client->index();
        $force = (bool) $input->getOption('force');

        $cards = $this->import($io, $index, 'default_cards', $input->getOption('default-file'), $force, $this->importer->importDefault(...));
        // Une nouvelle impression peut arriver sans traduction : elle sera complétée au prochain passage hebdomadaire.
        $french = ($force || $this->importer->isOlderThan('all_cards', self::FRENCH_INTERVAL_DAYS))
            && $this->import($io, $index, 'all_cards', $input->getOption('all-file'), $force, $this->importer->importFrench(...));

        if ($cards || $french) {
            $this->importer->refreshDefaults();
        }
        $this->history->snapshot();

        // Première fois : ~110 000 vignettes (1 Go). Ensuite, seulement les nouveautés.
        if (!$input->getOption('no-scan')) {
            $count = $this->indexer->run(static function (int $n) use ($io): void {
                if ($io->isVerbose()) {
                    $io->writeln(\sprintf('empreintes : %d', $n));
                }
            });
            $io->writeln(\sprintf('empreintes : %d calculées.', $count));
        }
        $io->success('Catalogue à jour.');

        return Command::SUCCESS;
    }

    /**
     * @param array<string, array{version: string, url: string}> $index
     * @param callable(string, callable(int): void): int         $import
     */
    private function import(SymfonyStyle $io, array $index, string $source, mixed $file, bool $force, callable $import): bool
    {
        $bulk = $index[$source] ?? throw new \RuntimeException(\sprintf('Export Scryfall « %s » introuvable.', $source));
        if (!$force && $this->importer->lastVersion($source) === $bulk['version']) {
            $io->writeln(\sprintf('%s : déjà à jour.', $source));

            return false;
        }
        $path = \is_string($file) ? $file : $this->client->download($bulk['url']);
        try {
            $started = microtime(true);
            $count = $import($path, static function (int $n) use ($io, $source): void {
                if ($io->isVerbose()) {
                    $io->writeln(\sprintf('%s : %d', $source, $n));
                }
            });
            $this->importer->markDone($source, $bulk['version'], $count);
            $io->writeln(\sprintf('%s : %d lignes en %.0f s.', $source, $count, microtime(true) - $started));
        } finally {
            if (!\is_string($file)) {
                unlink($path);
            }
        }

        return true;
    }
}
