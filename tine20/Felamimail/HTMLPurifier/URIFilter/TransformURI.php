<?php
/**
 * Tine 2.0
 * 
 * uri filter
 *
 * @package     Felamimail
 * @subpackage  HTMLPurifier
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Philipp Schüle <p.schuele@metaways.de>
 * @copyright   Copyright (c) 2013-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * Felamimail_HTMLPurifier_AttrTransform_AValidator
 *
 */
class Felamimail_HTMLPurifier_URIFilter_TransformURI extends HTMLPurifier_URIFilter
{
    public $name = 'TransformURI';

    /**
     * if set, the external urls loaded by the browser (images, css url()) are collected here
     *
     * @var ArrayObject|null
     */
    public ?ArrayObject $externalResourceUrls = null;

    /**
     * if set ([model, id] of the message), external resources are rewritten to Felamimail.getExternalImage - the
     * server loads them (Felamimail_Controller_ExternalImage)
     *
     * @var array|null
     */
    public ?array $proxySource = null;

    /**
     * the placeholder of a blocked external image is the icon of its mimetype (a relative url: the browser loads it
     * from tine), this parameter has the cache id of the image
     * (Felamimail_Controller_ExternalImage::restoreOriginalUrls())
     */
    public const BLOCKED_IMAGE_PARAM = 'blocked_image';

    /**
     * file extensions of images with an own icon (images/icon-set/icon_mime_*.svg)
     */
    protected const IMAGE_ICON_EXTENSIONS = ['gif', 'ico', 'jpeg', 'jpg', 'png', 'svg', 'tif', 'tiff', 'webp'];

    /**
     * if set ([model, id] of the message), blocked external images (src of img) are replaced by a placeholder - with
     * the size the mail gives the image, like the placeholders of other mail clients. Other urls (e.g. css url()) are
     * removed.
     *
     * @var array|null
     */
    public ?array $placeholderSource = null;

    /**
     * filter
     * 
     * @param HTMLPurifier_URI $uri
     * @param HTMLPurifier_Config $config
     * @param HTMLPurifier_Context $context
     * @return boolean
     */
    public function filter(&$uri, $config, $context)
    {
        $token = $context->get('CurrentToken', true);
        if (Tinebase_Core::isLogLevel(Zend_Log::TRACE)) Tinebase_Core::getLogger()->trace(__METHOD__ . '::' . __LINE__ 
            . ' URI: ' . var_export($uri, TRUE) . ' ' 
            . ' TOKEN: ' . var_export($token, TRUE));


        $result = $this->_checkExternalUrl($uri, $token, $context->get('CurrentAttr', true));

        $isExternal = !empty($uri->host) && in_array($uri->scheme, ['http', 'https']);
        if (!$result && null !== $this->proxySource && $isExternal) {
            [$sourceModel, $sourceId] = $this->proxySource;
            $id = Felamimail_Controller_ExternalImage::getCacheId($sourceModel, $sourceId, $uri->toString());
            $query = 'method=Felamimail.getExternalImage&id=' . rawurlencode($id);
            $uri = new HTMLPurifier_URI(null, null, null, null, 'index.php', $query, null);
            return true;
        }

        $isImage = 'img' === ($token->name ?? null) && 'src' === $context->get('CurrentAttr', true);
        if (!$result && null !== $this->placeholderSource && $isExternal && $isImage) {
            [$sourceModel, $sourceId] = $this->placeholderSource;
            $id = Felamimail_Controller_ExternalImage::getCacheId($sourceModel, $sourceId, $uri->toString());
            $query = self::BLOCKED_IMAGE_PARAM . '=' . rawurlencode($id);
            $uri = new HTMLPurifier_URI(null, null, null, null, $this->_getImageIcon($uri), $query, null);
            return true;
        }

        return $result;
    }
    
    /**
     * icon of the mimetype of an image - the image isn't loaded, so only the extension in its url tells the type.
     * Without a known one: the general icon of images
     */
    protected function _getImageIcon(HTMLPurifier_URI $uri): string
    {
        $extension = strtolower(pathinfo((string)$uri->path, PATHINFO_EXTENSION));
        return 'images/icon-set/' . (in_array($extension, self::IMAGE_ICON_EXTENSIONS, true) ?
            'icon_mime_' . $extension : 'icon_file_image') . '.svg';
    }

    /**
     * check external url
     * 
     * @param HTMLPurifier_URI $uri
     * @param HTMLPurifier_Token $token
     * @param string|null $attr attribute of the uri (null: not in an attribute)
     * @return boolean
     * 
     * @todo use a different namespace for src= e.g. tine20:src= $context->attr[tine20:URI] = OR use "library/extjs/blank.gif?resourceURI"
     */
    protected function _checkExternalUrl($uri, $token, $attr = null)
    {
        // remove URIs with no scheme (relative paths like /content/tmp/...)
        if (empty($uri->host)) {
            return !empty($uri->scheme);
        }

        $result = in_array($uri->scheme, array('http', 'https', 'mailto'));
        
        // only allow external urls in links (href) for the moment - urls in the style attribute of a link
        // (css url(), e.g. background-image) are loaded as images by the browser
        $result = $result && $token->name === 'a' && $attr === 'href';
        
//         if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ 
//             . ' Moving uri to another namespace and replace current uri with blank.gif: ' . $uri->toString());
        
//         //$scheme, $userinfo, $host, $port, $path, $query, $fragment
//         $uri = new HTMLPurifier_URI('http', null, $_SERVER['SERVER_NAME'] . $_SERVER['REQUEST_URI'], null,
//             '/index.php', 'Felamimail.getResource&uri=' . base64_encode($uri->toString()) . '&type=' . $token->name, null);
        
        if (! $result && null !== $this->externalResourceUrls && in_array($uri->scheme, ['http', 'https'])) {
            $this->externalResourceUrls[] = $uri->toString();
        }

        if (! $result) {
            if (Tinebase_Core::isLogLevel(Zend_Log::TRACE)) Tinebase_Core::getLogger()->trace(__METHOD__ . '::' . __LINE__ 
                . ' Remove  URI: ' . $uri->toString());
        }
        
        return $result;
    }
}
