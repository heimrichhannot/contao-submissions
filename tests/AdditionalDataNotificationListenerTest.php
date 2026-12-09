<?php

declare(strict_types=1);

namespace HeimrichHannot\Submissions\Tests;

use Contao\CoreBundle\String\SimpleTokenParser;
use HeimrichHannot\Submissions\EventListener\Integration\AdditionalDataNotificationListener;
use HeimrichHannot\Submissions\Manager\AdditionalDataRenderer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Symfony\Component\Translation\Translator;
use Terminal42\NotificationCenterBundle\Config\MessageConfig;
use Terminal42\NotificationCenterBundle\Event\CreateParcelEvent;
use Terminal42\NotificationCenterBundle\Parcel\Parcel;
use Terminal42\NotificationCenterBundle\Parcel\Stamp\TokenCollectionStamp;
use Terminal42\NotificationCenterBundle\Token\Definition\Factory\CoreTokenDefinitionFactory;
use Terminal42\NotificationCenterBundle\Token\Token;
use Terminal42\NotificationCenterBundle\Token\TokenCollection;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

class AdditionalDataNotificationListenerTest extends TestCase
{
    public function testAdditionalFieldsUseSavedLabelsAndKeepExistingTokens(): void
    {
        $listener = $this->listener();
        $submission = [
            'additionalData' => '{"topic":"code","people":{"1":{"name":"Anna"},"2":{"name":"Jan"}},"notes":"&lt;b&gt;R&D\'s&lt;/b&gt; &#123;&#123;example&#125;&#125;","empty":null,"zero":"0"}',
            'additionalDataMeta' => '{"topic":{"label":"Thema","options":{"code":"Beschriftung"}},"name":{"label":"Name"}}',
        ];
        $existing = [
            'form_topic' => 'code',
            'form_topic_code' => '1',
            'form_attachment_upload' => 'files/report.pdf',
            'raw_data' => 'Existing summary',
        ];
        $event = $this->event(7, $existing);
        $unrelated = $this->event(8, $existing);

        $listener->withSubmission(7, $submission, static function () use ($listener, $event, $unrelated): void {
            $listener->onCreateParcel($unrelated);
            $listener->onCreateParcel($event);
        });

        $tokens = $event->getParcel()->getStamp(TokenCollectionStamp::class)->tokenCollection->forSimpleTokenParser();
        $parser = new SimpleTokenParser(new ExpressionLanguage());
        self::assertSame('Thema: Beschriftung', $parser->parse('##submission_label_topic##: ##submission_field_topic##', $tokens));
        self::assertSame("1. Name: Anna\n2. Name: Jan", $tokens['submission_field_people']);
        self::assertSame("1. Name: Anna<br>\n2. Name: Jan", $tokens['submission_html_field_people']);
        self::assertSame("&lt;b&gt;R&D's&lt;/b&gt; &#123;&#123;example&#125;&#125;", $tokens['submission_field_notes']);
        self::assertSame('&lt;b&gt;R&amp;D&apos;s&lt;/b&gt; &#123;&#123;example&#125;&#125;', $tokens['submission_html_field_notes']);
        self::assertSame('Beschriftung', $tokens['submission_field_topic']);
        self::assertSame($tokens['submission_field_notes'], $tokens['form_notes']);
        self::assertSame($tokens['submission_field_people'], $tokens['form_people']);
        self::assertSame('People', $tokens['formlabel_people']);
        self::assertArrayNotHasKey('form_additionalData', $tokens);
        self::assertArrayNotHasKey('form_additionalDataMeta', $tokens);
        self::assertStringNotContainsString('Empty:', $tokens['submission_data']);
        self::assertStringContainsString('Zero: 0', $tokens['submission_data']);
        self::assertStringContainsString("1. Name: Anna<br>\n2. Name: Jan", $tokens['submission_html_data']);
        self::assertSame($existing, array_intersect_key($tokens, $existing));
        self::assertSame($existing, $unrelated->getParcel()->getStamp(TokenCollectionStamp::class)->tokenCollection->forSimpleTokenParser());

        $next = $this->event(7, $existing);
        $listener->onCreateParcel($next);
        self::assertSame($existing, $next->getParcel()->getStamp(TokenCollectionStamp::class)->tokenCollection->forSimpleTokenParser());
    }

    public function testMissingOrBrokenSnapshotsKeepExistingTokensUsable(): void
    {
        $listener = $this->listener();
        $event = $this->event(7, [
            'form_email' => 'test@example.org',
        ]);

        foreach ([[], [
            'additionalData' => 'invalid',
        ]] as $snapshot) {
            $listener->withSubmission(7, $snapshot, static fn () => $listener->onCreateParcel($event));
            self::assertSame([
                'form_email' => 'test@example.org',
            ], $event->getParcel()->getStamp(TokenCollectionStamp::class)->tokenCollection->forSimpleTokenParser());
        }

        $listener->withSubmission(7, [
            'additionalData' => '{"favorite_color":"blue"}',
            'additionalDataMeta' => 'invalid',
        ], static fn () => $listener->onCreateParcel($event));
        $tokens = $event->getParcel()->getStamp(TokenCollectionStamp::class)->tokenCollection->forSimpleTokenParser();
        self::assertSame('Favorite color', $tokens['submission_label_favorite_color']);
        self::assertSame('blue', $tokens['submission_field_favorite_color']);
        self::assertSame('blue', $tokens['form_favorite_color']);
    }

    private function listener(): AdditionalDataNotificationListener
    {
        return new AdditionalDataNotificationListener(
            new AdditionalDataRenderer(new Environment(new ArrayLoader()), new Translator('de')),
            new CoreTokenDefinitionFactory(),
        );
    }

    private function event(int $id, array $tokens): CreateParcelEvent
    {
        $collection = new TokenCollection();
        foreach ($tokens as $name => $value) {
            $collection->addToken(Token::fromValue($name, $value));
        }

        $parcel = new Parcel(MessageConfig::fromArray([
            'pid' => $id,
        ]));

        return new CreateParcelEvent($parcel->withStamp(new TokenCollectionStamp($collection)));
    }
}
