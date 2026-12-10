<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\WeatherStationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: WeatherStationRepository::class)]
#[ORM\Table(name: 'weather_station')]
#[UniqueEntity(fields: ['code'], message: 'Stacja o takim kodzie już istnieje.')]
class WeatherStation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'weatherStations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull(message: 'Wybierz miejscowość.')]
    private ?City $city = null;

    #[ORM\Column(length: 64, unique: true)]
    #[Assert\NotBlank(message: 'Kod stacji jest wymagany.')]
    #[Assert\Length(max: 64)]
    private string $code = '';

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank(message: 'Nazwa stacji jest wymagana.')]
    #[Assert\Length(max: 150)]
    private string $name = '';

    #[ORM\Column]
    private bool $active = true;

    /** @var Collection<int, Forecast> */
    #[ORM\OneToMany(targetEntity: Forecast::class, mappedBy: 'weatherStation', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $forecasts;

    public function __construct()
    {
        $this->forecasts = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCity(): ?City
    {
        return $this->city;
    }

    public function setCity(?City $city): static
    {
        $this->city = $city;

        return $this;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): static
    {
        $this->code = trim($code);

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = trim($name);

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }

    /** @return Collection<int, Forecast> */
    public function getForecasts(): Collection
    {
        return $this->forecasts;
    }

    public function addForecast(Forecast $forecast): static
    {
        if (!$this->forecasts->contains($forecast)) {
            $this->forecasts->add($forecast);
            $forecast->setWeatherStation($this);
        }

        return $this;
    }
}
