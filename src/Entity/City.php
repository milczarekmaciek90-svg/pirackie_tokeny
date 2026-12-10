<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CityRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CityRepository::class)]
#[ORM\Table(name: 'city')]
#[ORM\UniqueConstraint(name: 'uniq_city_name_country', columns: ['name', 'country'])]
#[UniqueEntity(fields: ['name', 'country'], message: 'Taka miejscowość w tym kraju już istnieje.')]
class City
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank(message: 'Nazwa miejscowości jest wymagana.')]
    #[Assert\Length(max: 120)]
    private string $name = '';

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Kraj jest wymagany.')]
    #[Assert\Length(max: 100)]
    private string $country = '';

    #[ORM\Column]
    #[Assert\NotNull(message: 'Szerokość geograficzna jest wymagana.')]
    #[Assert\Range(min: -90, max: 90, notInRangeMessage: 'Szerokość musi mieścić się w zakresie od -90 do 90.')]
    private ?float $latitude = null;

    #[ORM\Column]
    #[Assert\NotNull(message: 'Długość geograficzna jest wymagana.')]
    #[Assert\Range(min: -180, max: 180, notInRangeMessage: 'Długość musi mieścić się w zakresie od -180 do 180.')]
    private ?float $longitude = null;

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
        $this->name = trim($name);

        return $this;
    }

    public function getCountry(): string
    {
        return $this->country;
    }

    public function setCountry(string $country): static
    {
        $this->country = trim($country);

        return $this;
    }

    public function getLatitude(): ?float
    {
        return $this->latitude;
    }

    public function setLatitude(?float $latitude): static
    {
        $this->latitude = $latitude;

        return $this;
    }

    public function getLongitude(): ?float
    {
        return $this->longitude;
    }

    public function setLongitude(?float $longitude): static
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
