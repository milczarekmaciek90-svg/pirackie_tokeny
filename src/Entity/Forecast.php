<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ForecastRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ForecastRepository::class)]
#[ORM\Table(name: 'forecast')]
#[ORM\UniqueConstraint(name: 'uniq_forecast_station_time', columns: ['weather_station_id', 'forecast_time'])]
#[ORM\Index(name: 'idx_forecast_time', columns: ['forecast_time'])]
class Forecast
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'forecasts')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?WeatherStation $weatherStation = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $forecastTime;

    #[ORM\Column]
    private float $temperature = 0.0;

    #[ORM\Column]
    private float $windSpeed = 0.0;

    #[ORM\Column]
    private int $humidity = 0;

    #[ORM\Column]
    private int $pressure = 1013;

    #[ORM\Column(length: 64)]
    private string $weatherState = 'sun';

    public function __construct()
    {
        $this->forecastTime = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWeatherStation(): ?WeatherStation
    {
        return $this->weatherStation;
    }

    public function setWeatherStation(?WeatherStation $weatherStation): static
    {
        $this->weatherStation = $weatherStation;

        return $this;
    }

    public function getForecastTime(): \DateTimeImmutable
    {
        return $this->forecastTime;
    }

    public function setForecastTime(\DateTimeImmutable $forecastTime): static
    {
        $this->forecastTime = $forecastTime;

        return $this;
    }

    public function getTemperature(): float
    {
        return $this->temperature;
    }

    public function setTemperature(float $temperature): static
    {
        $this->temperature = $temperature;

        return $this;
    }

    public function getWindSpeed(): float
    {
        return $this->windSpeed;
    }

    public function setWindSpeed(float $windSpeed): static
    {
        $this->windSpeed = $windSpeed;

        return $this;
    }

    public function getHumidity(): int
    {
        return $this->humidity;
    }

    public function setHumidity(int $humidity): static
    {
        $this->humidity = $humidity;

        return $this;
    }

    public function getPressure(): int
    {
        return $this->pressure;
    }

    public function setPressure(int $pressure): static
    {
        $this->pressure = $pressure;

        return $this;
    }

    public function getWeatherState(): string
    {
        return $this->weatherState;
    }

    public function setWeatherState(string $weatherState): static
    {
        $this->weatherState = $weatherState;

        return $this;
    }
}
