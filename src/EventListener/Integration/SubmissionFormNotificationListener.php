<?php

namespace HeimrichHannot\Submissions\EventListener\Integration;

use Contao\Form;
use HeimrichHannot\Submissions\EventListener\Contao\FormDataHooks;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Terminal42\NotificationCenterBundle\EventListener\ProcessFormDataListener;

/** @internal */
#[AsDecorator(decorates: ProcessFormDataListener::class)]
class SubmissionFormNotificationListener extends ProcessFormDataListener
{
    public function __construct(
        #[AutowireDecorated]
        private readonly ProcessFormDataListener $inner,
        private readonly FormDataHooks $forms,
        private readonly AdditionalDataNotificationListener $additionalData,
    ) {
    }

    public function __invoke(array $submittedData, array $formData, ?array $files, array $labels, Form $form): void
    {
        $submission = $this->forms->takeNotificationData($form);
        if ([] === $submission) {
            ($this->inner)($submittedData, $formData, $files, $labels, $form);

            return;
        }

        $this->additionalData->withSubmission(
            (int) ($formData['nc_notification'] ?? 0),
            $submission,
            fn () => ($this->inner)($submittedData, $formData, $files, $labels, $form),
        );
    }
}
