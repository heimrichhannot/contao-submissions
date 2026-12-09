<?php

declare(strict_types=1);

namespace HeimrichHannot\Submissions\Tests\Manager;

use Codefog\HasteBundle\FileUploadNormalizer;
use Contao\CoreBundle\String\SimpleTokenParser;
use HeimrichHannot\Submissions\Manager\AdditionalDataRenderer;
use HeimrichHannot\Submissions\Manager\DcaManager;
use HeimrichHannot\Submissions\Manager\NotificationManager;
use HeimrichHannot\UtilsBundle\Util\DcaUtil;
use HeimrichHannot\UtilsBundle\Util\Utils;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Symfony\Component\Translation\Translator;
use Terminal42\NotificationCenterBundle\NotificationCenter;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

class NotificationManagerTest extends TestCase
{
    public function testAdditionalFieldsUseSavedLabelsAndReadableValues(): void
    {
        $manager = $this->manager();
        $submission = [
            'additionalData' => json_encode([
                'topic' => 'code',
                'people' => [
                    1 => [
                        'name' => 'Anna',
                    ],
                    2 => [
                        'name' => 'Jan',
                    ],
                ],
                'notes' => '&lt;b&gt;Text&lt;/b&gt; &#123;&#123;example&#125;&#125;',
                'empty' => null,
                'zero' => '0',
            ], JSON_THROW_ON_ERROR),
            'additionalDataMeta' => json_encode([
                'topic' => [
                    'label' => 'Thema',
                    'options' => [
                        'code' => 'Beschriftung',
                    ],
                ],
                'name' => [
                    'label' => 'Name',
                ],
            ], JSON_THROW_ON_ERROR),
        ];

        [$tokens, $raw, $filled] = $manager->generateTokens([
            'email' => 'test@example.org',
            'unmapped' => 'unrelated',
            ...$submission,
        ], [
            'email' => 'E-Mail',
        ], $submission);

        $parser = new SimpleTokenParser(new ExpressionLanguage());
        self::assertSame('Thema: Beschriftung', $parser->parse('##formlabel_topic##: ##form_topic##', $tokens));
        self::assertSame("1. Name: Anna\n2. Name: Jan", $tokens['form_people']);
        self::assertSame('&lt;b&gt;Text&lt;/b&gt; &#123;&#123;example&#125;&#125;', $tokens['form_notes']);
        self::assertSame('test@example.org', $tokens['form_email']);
        self::assertArrayNotHasKey('form_unmapped', $tokens);
        self::assertArrayNotHasKey('form_additionalData', $tokens);
        self::assertArrayNotHasKey('form_additionalDataMeta', $tokens);
        self::assertContains('Empty: ', $raw);
        self::assertNotContains('Empty: ', $filled);
        self::assertContains('Zero: 0', $filled);
    }

    public function testMissingOrBrokenSnapshotsKeepExistingTokensUsable(): void
    {
        $manager = $this->manager();

        foreach ([[], [
            'additionalData' => 'invalid',
        ]] as $snapshot) {
            [$tokens] = $manager->generateTokens([
                'email' => 'test@example.org',
            ], [], $snapshot);
            self::assertSame([
                'formlabel_email' => 'Email',
                'form_email' => 'test@example.org',
            ], $tokens);
        }

        [$tokens] = $manager->generateTokens([], [], [
            'additionalData' => '{"favorite_color":"blue"}',
            'additionalDataMeta' => 'invalid',
        ]);
        self::assertSame([
            'formlabel_favorite_color' => 'Favorite color',
            'form_favorite_color' => 'blue',
        ], $tokens);
    }

    private function manager(): NotificationManager
    {
        $dca = $this->createStub(DcaUtil::class);
        $dca->method('getDcaFields')->willReturnCallback(static fn ($table, $options) => $options->isHasEvalConditions() ? ['additionalData', 'additionalDataMeta'] : ['email', 'additionalData', 'additionalDataMeta']
        );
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
