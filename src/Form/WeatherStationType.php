<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\City;
use App\Entity\WeatherStation;
use App\Repository\CityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class WeatherStationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('city', EntityType::class, [
                'class' => City::class,
                'label' => 'Miejscowość',
                'placeholder' => 'Wybierz miejscowość',
                'choice_label' => static fn (City $city): string => sprintf('%s (%s)', $city->getName(), $city->getCountry()),
                'query_builder' => static fn (CityRepository $repository): QueryBuilder => $repository
                    ->createQueryBuilder('c')
                    ->orderBy('c.name', 'ASC'),
            ])
            ->add('code', TextType::class, [
                'label' => 'Kod stacji',
            ])
            ->add('name', TextType::class, [
                'label' => 'Nazwa stacji',
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'Aktywna',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => WeatherStation::class,
        ]);
    }
}
