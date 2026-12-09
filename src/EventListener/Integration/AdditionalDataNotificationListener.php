<?php

namespace HeimrichHannot\Submissions\EventListener\Integration;

use Contao\Input;
use Contao\StringUtil;
use HeimrichHannot\Submissions\Manager\AdditionalDataRenderer;
use HeimrichHannot\Submissions\NotificationType\OptInChallengeNotificationType;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Terminal42\NotificationCenterBundle\Event\CreateParcelEvent;
use Terminal42\NotificationCenterBundle\Event\GetTokenDefinitionsForNotificationTypeEvent;
use Terminal42\NotificationCenterBundle\NotificationType\FormGeneratorNotificationType;
use Terminal42\NotificationCenterBundle\Parcel\Stamp\TokenCollectionStamp;
use Terminal42\NotificationCenterBundle\Token\Definition\Factory\TokenDefinitionFactoryInterface;
use Terminal42\NotificationCenterBundle\Token\Definition\HtmlTokenDefinition;
use Terminal42\NotificationCenterBundle\Token\Definition\TextTokenDefinition;
use Terminal42\NotificationCenterBundle\Token\Token;

/** @internal */
class AdditionalDataNotificationListener
{
    /**
     * @var array{id: int, tokens: array<string, string>}|null
     */
    private ?array $current = null;

    public function __construct(
        private readonly AdditionalDataRenderer $renderer,
        private readonly TokenDefinitionFactoryInterface $definitions,
    ) {
    }

    public function withSubmission(int $notificationId, array $submission, callable $send): void
    {
        $previous = $this->current;
        $this->current = [
            'id' => $notificationId,
            'tokens' => $this->createTokens($submission),
        ];

        try {
            $send();
        } finally {
            $this->current = $previous;
        }
    }

    #[AsEventListener(priority: 128)]
    public function onCreateParcel(CreateParcelEvent $event): void
    {
        $parcel = $event->getParcel();
        if (null === $this->current || $this->current['id'] !== $parcel->getMessageConfig()->getNotification() || !$this->current['tokens']) {
            return;
        }

        $stamp = $parcel->getStamp(TokenCollectionStamp::class);
        if (!$stamp instanceof TokenCollectionStamp) {
            return;
        }

        $tokens = clone $stamp->tokenCollection;
        foreach ($this->current['tokens'] as $name => $value) {
            if (null === $tokens->getByName($name)) {
                $tokens->addToken(Token::fromValue($name, $value));
            }
        }

        $event->setParcel($parcel->withStamp(new TokenCollectionStamp($tokens)));
    }

    #[AsEventListener]
    public function onGetTokenDefinitions(GetTokenDefinitionsForNotificationTypeEvent $event): void
    {
        if (!\in_array($event->getNotificationType()->getName(), [FormGeneratorNotificationType::NAME, OptInChallengeNotificationType::NAME], true)) {
            return;
        }

        foreach ([
            'submission_field_*' => TextTokenDefinition::class,
            'submission_label_*' => TextTokenDefinition::class,
            'submission_data' => TextTokenDefinition::class,
            'submission_html_field_*' => HtmlTokenDefinition::class,
            'submission_html_label_*' => HtmlTokenDefinition::class,
            'submission_html_data' => HtmlTokenDefinition::class,
        ] as $name => $definition) {
            $event->addTokenDefinition($this->definitions->create($definition, $name, 'huhsub.' . $name));
        }
    }

    /**
     * @return array<string, string>
     */
    private function createTokens(array $submission): array
    {
        $data = $submission['additionalData'] ?? null;
        $metadata = $submission['additionalDataMeta'] ?? null;
        $fields = $this->renderer->notificationCells(
            \is_array($data) || \is_string($data) ? $data : null,
            \is_array($metadata) || \is_string($metadata) ? $metadata : null,
        );
        unset($fields['additionalData'], $fields['additionalDataMeta']);
        if (!$fields) {
            return [];
        }

        $tokens = [];
        $lines = [];
        $htmlLines = [];
        foreach ($fields as $name => $field) {
            $label = $this->textTokenValue($field['label']);
            $value = $this->textTokenValue($field['value']);
            $htmlLabel = Input::encodeInsertTags(StringUtil::specialchars($field['label'], false, true));
            $htmlValue = nl2br(Input::encodeInsertTags(StringUtil::specialchars($field['value'], false, true)), false);
            $tokens['submission_label_' . $name] = $label;
            $tokens['submission_field_' . $name] = $value;
            $tokens['submission_html_label_' . $name] = $htmlLabel;
            $tokens['submission_html_field_' . $name] = $htmlValue;
            $tokens['formlabel_' . $name] = $label;
            $tokens['form_' . $name] = $value;

            if ('' !== $value) {
                $lines[] = $label . ': ' . $value;
                $htmlLines[] = $htmlLabel . ': ' . $htmlValue;
            }
        }

        $tokens['submission_data'] = implode("\n", $lines);
        $tokens['submission_html_data'] = implode("<br>\n", $htmlLines);

        return $tokens;
    }

    private function textTokenValue(string $value): string
    {
        // Keep ordinary text punctuation while preventing markup and insert tags in submitted values.
        return strtr(Input::encodeInsertTags($value), [
            '<' => '&lt;',
            '>' => '&gt;',
        ]);
    }
}
