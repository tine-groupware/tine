<?php

/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     Felamimail
 * @subpackage  HTMLPurifier
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 */

declare(strict_types=1);

/**
 * removes relative URIs (no scheme, no host) from mail bodies
 *
 * the browser resolves them against the tine server: images, css (url()) etc. of a mail would be loaded from tine
 * itself - e.g. assets of the website a mail was generated from (a README with "./lib/assets/logo.png"), which tine
 * answers with the login of the WebDAV catch-all. Fragment-only URIs (#anchor) don't load anything and are kept.
 */
class Felamimail_HTMLPurifier_URIFilter_RemoveRelativeURI extends HTMLPurifier_URIFilter
{
    public $name = 'RemoveRelativeURI';

    /**
     * @param HTMLPurifier_URI $uri
     * @param HTMLPurifier_Config $config
     * @param HTMLPurifier_Context $context
     * @return bool false: remove the URI
     */
    public function filter(&$uri, $config, $context)
    {
        if (!empty($uri->scheme) || !empty($uri->host)) {
            return true;
        }

        return (string) $uri->path === '' && $uri->query === null && $uri->fragment !== null;
    }
}
