<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\City;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class CityType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Nazwa miejscowości',
            ])
            ->add('country', TextType::class, [
                'label' => 'Kraj',
            ])
            ->add('latitude', NumberType::class, [
                'label' => 'Szerokość geograficzna',
                'html5' => true,
                'scale' => 6,
                'attr' => [
                    'step' => 'any',
                    'min' => -90,
                    'max' => 90,
                ],
            ])
            ->add('longitude', NumberType::class, [
                'label' => 'Długość geograficzna',
                'html5' => true,
                'scale' => 6,
                'attr' => [
                    'step' => 'any',
                    'min' => -180,
                    'max' => 180,
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => City::class,
        ]);
    }
}
