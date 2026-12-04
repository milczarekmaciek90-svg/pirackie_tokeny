<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CityRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CityRepository::class)]
#[ORM\Table(name: 'city')]
#[ORM\UniqueConstraint(name: 'uniq_city_name_country', columns: ['name', 'country'])]
class City
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120)]
    private string $name = '';

    #[ORM\Column(length: 100)]
    private string $country = '';

    #[ORM\Column]
    private float $latitude = 0.0;

    #[ORM\Column]
    private float $longitude = 0.0;

    /** @var Collection<int, WeatherStation> */
    #[ORM\OneToMany(targetEntity: WeatherStation::class, mappedBy: 'city', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $weatherStations;

    public function __construct()
    {
        $this->weatherStations = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getCountry(): string
    {
        return $this->country;
    }

    public function setCountry(string $country): static
    {
        $this->country = $country;

        return $this;
    }

    public function getLatitude(): float
    {
        return $this->latitude;
    }

    public function setLatitude(float $latitude): static
    {
        $this->latitude = $latitude;

        return $this;
    }

    public function getLongitude(): float
    {
        return $this->longitude;
    }

    public function setLongitude(float $longitude): static
    {
        $this->longitude = $longitude;

        return $this;
    }

    /** @return Collection<int, WeatherStation> */
    public function getWeatherStations(): Collection
    {
        return $this->weatherStations;
    }

    public function addWeatherStation(WeatherStation $station): static
    {
        if (!$this->weatherStations->contains($station)) {
            $this->weatherStations->add($station);
            $station->setCity($this);
        }

        return $this;
    }
}
