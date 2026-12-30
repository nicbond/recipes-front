<?php

namespace App\Form\Consumer;

use App\Model\User\EmailChange;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class EmailChangeType extends AbstractType
{
    /**
     * @param FormBuilderInterface<EmailChange> $builder
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('newEmail', EmailType::class, [
                'label' => 'form.user.new_email',
                'translation_domain' => 'form',
                'required' => true,
                'attr' => [
                    'autocomplete' => 'email',
                ],
            ])
            ->add('currentPassword', PasswordType::class, [
                'label' => 'form.user.current_password',
                'translation_domain' => 'form',
                'required' => true,
                'attr' => [
                    'autocomplete' => 'current-password',
                ],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => EmailChange::class,
            'csrf_protection' => true,
        ]);
    }
}
