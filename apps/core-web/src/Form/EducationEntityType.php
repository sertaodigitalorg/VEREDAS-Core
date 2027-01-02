<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Form;

use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class EducationEntityType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var array<string, mixed> $registry */
        $registry = $options['registry'];
        /** @var array<int, array<string, mixed>> $fields */
        $fields = $registry['fields'] ?? [];

        foreach ($fields as $field) {
            $builder->add($field['property'], $this->resolveType($field), $this->resolveOptions($field));

            // Reject missing values before mapping them to non-nullable setters on account registries.
            if (\in_array($registry['slug'] ?? null, ['gestores', 'monitores', 'usuarios-internos'], true) && ($field['required'] ?? false)) {
                $builder->get($field['property'])->addModelTransformer(new CallbackTransformer(
                    static fn (mixed $value): mixed => $value,
                    static fn (mixed $value): mixed => $value ?? throw new TransformationFailedException(
                        invalidMessage: 'This value should not be blank.',
                    ),
                ));
            }
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'registry' => [],
            'data_class' => null,
        ]);

        $resolver->setAllowedTypes('registry', 'array');
        $resolver->setNormalizer('data_class', static function (Options $options, mixed $value): ?string {
            if (null !== $value) {
                return $value;
            }

            /** @var array<string, mixed> $registry */
            $registry = $options['registry'];

            return isset($registry['entity']) && \is_string($registry['entity']) ? $registry['entity'] : null;
        });
    }

    /**
     * @param array<string, mixed> $field
     */
    private function resolveType(array $field): string
    {
        return match ($field['type'] ?? 'text') {
            'boolean_choice', 'choice', 'roles' => ChoiceType::class,
            'email' => EmailType::class,
            'date' => DateType::class,
            'datetime' => DateTimeType::class,
            'entity' => EntityType::class,
            'integer' => IntegerType::class,
            'password' => PasswordType::class,
            'textarea' => TextareaType::class,
            'time' => TimeType::class,
            default => TextType::class,
        };
    }

    /**
     * @param array<string, mixed> $field
     *
     * @return array<string, mixed>
     */
    private function resolveOptions(array $field): array
    {
        $options = [
            'label' => $field['label'],
            'required' => $field['required'] ?? false,
        ];

        return match ($field['type'] ?? 'text') {
            'boolean_choice' => $options + [
                'choices' => ['Sim' => true, 'Nao' => false],
                'placeholder' => 'Selecione',
            ],
            'roles' => $options + [
                'choices' => $field['choices'] ?? [],
                'multiple' => true,
                'expanded' => false,
            ],
            'choice' => $options + [
                'choices' => $this->choicesToMap($field['choices'] ?? []),
                'placeholder' => 'Selecione',
            ],
            'date' => $options + [
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ],
            'datetime' => $options + [
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ],
            'entity' => $this->entityOptions($field, $options),
            'textarea' => $options + ['attr' => ['rows' => 4]],
            'time' => $options + [
                'widget' => 'single_text',
                'input' => 'string',
            ],
            default => $options,
        };
    }

    /**
     * @param array<int, string> $choices
     *
     * @return array<string, string>
     */
    private function choicesToMap(array $choices): array
    {
        $mapped = [];
        foreach ($choices as $choice) {
            $mapped[$choice] = $choice;
        }

        return $mapped;
    }

    /**
     * @param array<string, mixed> $field
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function entityOptions(array $field, array $options): array
    {
        /** @var class-string<object>|null $class */
        $class = $field['class'] ?? null;
        /** @var string $choiceLabel */
        $choiceLabel = $field['choice_label'] ?? 'id';
        /** @var string $activeField */
        $activeField = $field['active_field'] ?? 'isActive';

        return $options + [
            'class' => $class,
            'choice_label' => $choiceLabel,
            'placeholder' => 'Selecione',
            'query_builder' => static fn (EntityRepository $repository) => $repository->createQueryBuilder('item')
                    ->andWhere('item.'.$activeField.' = :isActive')
                    ->setParameter('isActive', true)
                    ->orderBy('item.'.$choiceLabel, 'ASC'),
        ];
    }
}
