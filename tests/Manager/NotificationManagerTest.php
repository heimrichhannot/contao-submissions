<?php

declare(strict_types=1);

namespace HeimrichHannot\Submissions\Tests\Manager;

use Codefog\HasteBundle\FileUploadNormalizer;
use HeimrichHannot\Submissions\Manager\AdditionalDataRenderer;
use HeimrichHannot\Submissions\Manager\DcaManager;
use HeimrichHannot\Submissions\Manager\NotificationManager;
use HeimrichHannot\UtilsBundle\Util\DcaUtil;
use HeimrichHannot\UtilsBundle\Util\Utils;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Translation\Translator;
use Terminal42\NotificationCenterBundle\NotificationCenter;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

#[BackupGlobals(true)]
class NotificationManagerTest extends TestCase
{
    public function testOptInTokensIncludeReadableAdditionalFields(): void
    {
        [$tokens, $raw, $filled] = $this->manager()->generateTokens([
            'email' => 'editors@example.com',
            'unmapped' => 'Unrelated',
            'additionalData' => '{"topic":"code","people":{"1":{"name":"Anna"},"2":{"name":"Jan"}},"notes":"R&D &lt;text&gt; &#123;&#123;example&#125;&#125;","empty":null,"zero":"0","email":"unused@example.com"}',
            'additionalDataMeta' => '{"topic":{"label":"Thema & Bereich < 10","options":{"code":"Beschriftung"}},"name":{"label":"Name"}}',
        ], [
            'topic' => 'Current label',
        ]);

        self::assertSame('editors@example.com', $tokens['form_email']);
        self::assertSame('Beschriftung', $tokens['form_topic']);
        self::assertSame('Thema & Bereich &lt; 10', $tokens['formlabel_topic']);
        self::assertSame("1. Name: Anna\n2. Name: Jan", $tokens['form_people']);
        self::assertSame('R&D &lt;text&gt; &#123;&#123;example&#125;&#125;', $tokens['form_notes']);
        self::assertArrayNotHasKey('form_unmapped', $tokens);
        self::assertArrayNotHasKey('form_additionalData', $tokens);
        self::assertContains('Empty: ', $raw);
        self::assertNotContains('Empty: ', $filled);
        self::assertContains('Zero: 0', $filled);
    }

    public function testConfirmationDataCombinesFilteredValuesAndSavedAdditionalFields(): void
    {
        $manager = $this->manager();
        $row = [
            'email' => 'editors@example.com',
            'internal' => 'Hidden',
            'additionalData' => '{"favorite_color":"blue","internal":"Old internal value"}',
            'additionalDataMeta' => 'invalid',
        ];

        $cachedLabels = [
            'favorite_color' => 'Chosen shade &amp; tone',
        ];
        [$data, $labels] = $manager->prepareSubmittedData($row, $cachedLabels);
        self::assertSame([
            'email' => 'editors@example.com',
            'favorite_color' => 'blue',
        ], $data);
        self::assertSame([
            'favorite_color' => 'Chosen shade &amp; tone',
        ], $labels);

        [$tokens] = $manager->generateTokens($row, $cachedLabels);
        self::assertSame('Chosen shade & tone', $tokens['formlabel_favorite_color']);

        [$tokens] = $manager->generateTokens(array_replace($row, [
            'additionalData' => 'invalid',
        ]), []);
        self::assertSame([
            'formlabel_email' => 'Email',
            'form_email' => 'editors@example.com',
        ], $tokens);
    }

    private function manager(): NotificationManager
    {
        $dca = $this->createStub(DcaUtil::class);
        $dca->method('getDcaFields')->willReturnCallback(static function ($table, $options): array {
            $GLOBALS['TL_DCA'][$table]['fields'] = [
                'email' => [],
                'internal' => [],
                'additionalData' => [],
                'additionalDataMeta' => [],
            ];

            return $options->isHasEvalConditions()
                ? ['internal', 'additionalData', 'additionalDataMeta']
                : array_keys($GLOBALS['TL_DCA'][$table]['fields']);
        });
        $container = new Container();
        $container->set(DcaUtil::class, $dca);

        return new NotificationManager(
            new DcaManager(new Utils($container)),
            $this->createStub(FileUploadNormalizer::class),
            $this->createStub(NotificationCenter::class),
            new AdditionalDataRenderer(new Environment(new ArrayLoader()), new Translator('de')),
        );
    }
}
