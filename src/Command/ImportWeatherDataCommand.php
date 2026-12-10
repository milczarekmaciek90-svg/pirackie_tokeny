<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\WeatherDataImporter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:weather:import',
    description: 'Importuje wygenerowane dane pogodowe (JSON) do bazy danych.'
)]
final class ImportWeatherDataCommand extends Command
{
    public function __construct(
        private readonly WeatherDataImporter $importer,
        private readonly string $defaultDataPath,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument(
            'file',
            InputArgument::OPTIONAL,
            'Ścieżka do pliku JSON z danymi pogodowymi',
            $this->defaultDataPath
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $filePath = (string) $input->getArgument('file');

        if (!is_file($filePath)) {
            $output->writeln(sprintf('<error>Nie znaleziono pliku: %s</error>', $filePath));

            return Command::FAILURE;
        }

        try {
            /** @var array<string, mixed> $dataset */
            $dataset = json_decode((string) file_get_contents($filePath), true, 512, JSON_THROW_ON_ERROR);
            $count = $this->importer->import($dataset);
        } catch (\Throwable $e) {
            $output->writeln(sprintf('<error>Błąd importu: %s</error>', $e->getMessage()));

            return Command::FAILURE;
        }

        $output->writeln(sprintf('<info>Zaimportowano %d wpisów prognoz z %s.</info>', $count, $filePath));

        return Command::SUCCESS;
    }
}
