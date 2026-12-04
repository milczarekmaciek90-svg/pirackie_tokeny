<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\WeatherDataGenerator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:weather:generate',
    description: 'Generuje syntetyczne dane pogodowe dla poszczególnych miast do pliku JSON.',
)]
final class GenerateWeatherDataCommand extends Command
{
    public function __construct(
        private readonly WeatherDataGenerator $weatherDataGenerator,
        private readonly string $projectDir = '',
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('days', 'd', InputOption::VALUE_REQUIRED, 'Liczba dni prognozy (1-30)', '7')
            ->addOption('city', 'c', InputOption::VALUE_REQUIRED, 'Opcjonalna nazwa pojedynczego miasta')
            ->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'Ścieżka docelowa pliku JSON', 'data/generated_weather.json');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $days = (int) $input->getOption('days');
        $city = $input->getOption('city');
        $outputPathOption = (string) $input->getOption('output');

        try {
            if (is_string($city) && trim($city) !== '') {
                $cityData = $this->weatherDataGenerator->generateForCity($city, $days);
                $dataset = [
                    'metadata' => [
                        'generated_at' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
                        'days' => $days,
                        'interval_hours' => WeatherDataGenerator::INTERVAL_HOURS,
                    ],
                    'cities' => [$cityData],
                ];
            } else {
                $dataset = $this->weatherDataGenerator->generateDataset($days);
            }
        } catch (\InvalidArgumentException $exception) {
            $io->error($exception->getMessage());

            return Command::INVALID;
        }

        $targetPath = $this->resolveOutputPath($outputPathOption);
        $directory = dirname($targetPath);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            $io->error(sprintf('Nie udało się utworzyć katalogu: %s', $directory));

            return Command::FAILURE;
        }

        $json = json_encode(
            $dataset,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );

        if (file_put_contents($targetPath, $json . PHP_EOL) === false) {
            $io->error(sprintf('Nie udało się zapisać pliku: %s', $targetPath));

            return Command::FAILURE;
        }

        $citiesCount = count($dataset['cities']);
        $io->success(sprintf('Wygenerowano dane pogodowe dla %d miast(a) w pliku: %s', $citiesCount, $targetPath));

        return Command::SUCCESS;
    }

    private function resolveOutputPath(string $outputPath): string
    {
        if (str_starts_with($outputPath, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $outputPath) === 1) {
            return $outputPath;
        }

        $baseDir = $this->projectDir !== '' ? $this->projectDir : dirname(__DIR__, 2);

        return rtrim($baseDir, '/\\') . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $outputPath);
    }
}
