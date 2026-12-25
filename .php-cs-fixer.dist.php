<?php

return new PhpCsFixer\Config()
    ->setUnsupportedPhpVersionAllowed(true) // CI also runs on PHP 8.6, which the fixer does not officially support yet.
    ->setRiskyAllowed(true)
    ->setRules(['@Symfony' => true, '@Symfony:risky' => true, 'declare_strict_types' => true])
    ->setFinder(new PhpCsFixer\Finder()->in([__DIR__.'/src', __DIR__.'/tests', __DIR__.'/migrations']))
    ->setCacheFile(__DIR__.'/var/.php-cs-fixer.cache');
