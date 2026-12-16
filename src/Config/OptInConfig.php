<?php

namespace HeimrichHannot\Submissions\Config;

use Contao\CoreBundle\OptIn\OptIn;

class OptInConfig
{
    public const TOKEN_PREFIX = 'huhSu-';

    public static function supportsCustomValidity(): bool
    {
        $parameters = (new \ReflectionMethod(OptIn::class, 'create'))->getParameters();

        return isset($parameters[3]) && 'validUntil' === $parameters[3]->getName();
    }
}
