<?php

namespace Grav\Plugin\DomainExpiry;

use Grav\Common\Grav;

/**
 * The plugin's sentences, in the language of the reader.
 */
class Text
{
    /** @var Grav */
    private $grav;

    /** @var string[] */
    private $languages;

    /** @param string|null $language the reader's language; the site's own when there is none */
    public function __construct(Grav $grav, $language = null)
    {
        $this->grav = $grav;
        $site = $grav['language']->getLanguage() ?: $grav['config']->get('site.default_lang');
        $this->languages = array_values(array_unique(array_filter([$language, $site, 'en'], 'is_string')));
    }

    /** @param string|int ...$values what goes in the places of the sentence */
    public function of($key, ...$values)
    {
        return (string) $this->grav['language']->translate(array_merge(['PLUGIN_DOMAIN_EXPIRY.' . $key], $values), $this->languages);
    }

    /** "in 12 days", "today", "3 days ago" */
    public function when($expires)
    {
        $days = Report::days($expires);

        if ($days === 0) {
            return $this->of('TODAY');
        }

        return $days > 0 ? $this->of('IN_DAYS', $days) : $this->of('DAYS_AGO', -$days);
    }
}
