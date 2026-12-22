<?php

declare(strict_types=1);

namespace App\FormType;

use App\Dto\TalentData;
use App\Enum\TierEnum;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Back office edit form of a talent and its five tiers (one sub-form per tier, named after its value).
 *
 * @extends AbstractType<TalentData>
 */
class TalentEditType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'Nom'])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'empty_data' => '',
            ])
            ->add('note', TextareaType::class, [
                'label' => 'Notes',
                'required' => false,
                'empty_data' => '',
            ])
        ;

        $tiers = $builder->create('tiers', FormType::class, ['label' => false]);
        foreach (TierEnum::cases() as $tier) {
            $tiers->add($tier->value, TalentTierType::class, ['label' => $tier->label()]);
        }
        $builder->add($tiers);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TalentData::class,
        ]);
    }
}
