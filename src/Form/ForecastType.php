<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Forecast;
use App\Entity\WeatherStation;
use App\Repository\WeatherStationRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ForecastType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('weatherStation', EntityType::class, [
                'class' => WeatherStation::class,
                'label' => 'Stacja pomiarowa',
                'placeholder' => 'Wybierz stację',
                'choice_label' => static fn (WeatherStation $station): string => sprintf(
                    '%s — %s (%s)',
                    $station->getCity()?->getName() ?? '',
                    $station->getName(),
                    $station->getCode(),
                ),
                'query_builder' => static fn (WeatherStationRepository $repository): QueryBuilder => $repository
                    ->createQueryBuilder('s')
                    ->innerJoin('s.city', 'c')
                    ->addSelect('c')
                    ->orderBy('c.name', 'ASC')
                    ->addOrderBy('s.name', 'ASC'),
            ])
            ->add('forecastTime', DateTimeType::class, [
                'label' => 'Czas prognozy',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('temperature', NumberType::class, [
                'label' => 'Temperatura (°C)',
                'html5' => true,
                'scale' => 1,
                'attr' => ['step' => '0.1', 'min' => -90, 'max' => 60],
            ])
            ->add('windSpeed', NumberType::class, [
                'label' => 'Prędkość wiatru (km/h)',
                'html5' => true,
                'scale' => 1,
                'attr' => ['step' => '0.1', 'min' => 0, 'max' => 500],
            ])
            ->add('humidity', IntegerType::class, [
                'label' => 'Wilgotność (%)',
                'attr' => ['min' => 0, 'max' => 100],
            ])
            ->add('pressure', IntegerType::class, [
                'label' => 'Ciśnienie (hPa)',
                'attr' => ['min' => 800, 'max' => 1100],
            ])
            ->add('weatherState', ChoiceType::class, [
                'label' => 'Stan pogody',
                'choices' => Forecast::WEATHER_STATES,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Forecast::class,
        ]);
    }
}
