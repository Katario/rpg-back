<?php

declare(strict_types=1);

namespace App\FormType;

use App\Dto\TalentTierData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<TalentTierData>
 */
class TalentTierType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('requiredPoints', IntegerType::class, [
                'label' => 'Seuil (pts)',
                'required' => false,
                'attr' => ['min' => 0],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'empty_data' => '',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TalentTierData::class,
            'empty_data' => static fn (): TalentTierData => new TalentTierData(),
        ]);
    }
}
