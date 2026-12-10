<?php
/**
 * Tinebase Twig class
 *
 * @package     Tinebase
 * @subpackage  Twig
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 * @copyright   Copyright (c) 2017-2023 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */

use Twig\Extra\CssInliner\CssInlinerExtension;
use Twig\Extra\Html\HtmlExtension;


/**
 * Tinebase Twig class
 *
 * @package     Tinebase
 * @subpackage  Twig
 *
 */
class Tinebase_Twig
{
    public const TWIG_AUTOESCAPE = 'autoEscape';
    public const TWIG_LOADER = 'loader';
    public const TWIG_CACHE = 'cache';
    /**
     * what the template renders, e.g. TEMPLATE_CONTEXT_DOCX - functions like renderMarkdown() depend on it
     */
    public const TWIG_TEMPLATE_CONTEXT = 'templateContext';

    public const TEMPLATE_CONTEXT_DOCX = 'docx';

    /**
     * @var Twig_Environment
     */
    protected $_twigEnvironment = null;

    protected ?string $_templateContext = null;

    public function __construct(protected Zend_Locale $_locale, protected Zend_Translate $_translate, array $_options = [])
    {
        $this->_templateContext = $_options[self::TWIG_TEMPLATE_CONTEXT] ?? null;

        if (isset($_options[self::TWIG_LOADER])) {
            $twigLoader = $_options[self::TWIG_LOADER];
        } else {
            $twigLoader = new Twig\Loader\ChainLoader([
                new Tinebase_Twig_TineLoader(),
                new Twig\Loader\FilesystemLoader(['./'], dirname(__DIR__)),
            ]);
        }

        if (!defined('TINE20_BUILDTYPE') || TINE20_BUILDTYPE === Tinebase_Config::BUILD_TYPE_DEVELOPMENT
            || (isset($_options[self::TWIG_CACHE]) && !$_options[self::TWIG_CACHE])
        ) {
            $cacheDir = false;
        } else {
            $cacheDir = rtrim(Tinebase_Core::getCacheDir(), '/') . '/tine20Twig';
            if (!is_dir($cacheDir)) {
                mkdir($cacheDir, 0777, true);
            }
        }

        $options = [
            'cache' => $cacheDir ? new Tinebase_Twig_ImprovedFileCache($cacheDir) : $cacheDir,
        ];

        if (isset($_options[self::TWIG_AUTOESCAPE])) {
            $options['autoescape'] = $_options[self::TWIG_AUTOESCAPE];
        }
        $this->_twigEnvironment = new Twig\Environment($twigLoader, $options);
        
        /** @noinspection PhpUndefinedMethodInspection */
        /** @noinspection PhpUnusedParameterInspection */
        $this->_twigEnvironment->getExtension(Twig\Extension\EscaperExtension::class)->setEscaper('json', fn($twigEnv, $string, $charset) => json_encode($string));

        $this->_twigEnvironment->addExtension(new Twig_Extensions_Extension_Intl());
        $this->_twigEnvironment->addExtension(new CssInlinerExtension());
        $this->_twigEnvironment->addExtension(new HtmlExtension());
        $this->_twigEnvironment->addExtension(new Tinebase_Twig_BootstrapEmailExtension());
        $this->_twigEnvironment->addExtension(new Twig\Extension\SandboxExtension(new Tinebase_Twig_SecurityPolicy(), true));

        $this->_addTwigFunctions();

        $this->_addGlobals();
    }

    protected function _addGlobals()
    {
        $tbConfig = Tinebase_Config::getInstance();

        $account = Tinebase_Core::getUser();
        try {
            $contact = $account instanceof Tinebase_Model_User ? Addressbook_Controller_Contact::getInstance()->getContactByUserId(
                $account->getId(),
                true) : null;
        } catch (\Exception $e) {
            $contact = null;
        }
        $enablePublicPages = Tinebase_Application::getInstance()->isInstalled(GDPR_Config::APP_NAME, true) &&
            GDPR_Config::getInstance()->get(GDPR_Config::ENABLE_PUBLIC_PAGES);

        $logoContent = [
            'b' => null,
            'i' => null,
        ];
        foreach (array_keys($logoContent) as $logoType) {
            try {
                $logoContent[$logoType] = Tinebase_Controller::getInstance()->getLogo($logoType);
            } catch (Exception $e) {
                if (Tinebase_Core::isLogLevel(Tinebase_Log::ERR)) {
                    Tinebase_Core::getLogger()->err(__METHOD__ . '::' . __LINE__
                        . ' ' . ($logoType === 'i' ? 'Installation' : 'Branding') .  ' logo broken');
                }
                $response = new \Laminas\Diactoros\Response();
                $logoContent[$logoType] = $response;
                Tinebase_Exception::log($e);
            }
        }

        $globals = [
            Addressbook_Config::INSTALLATION_REPRESENTATIVE => $enablePublicPages
                ? Addressbook_Config::getInstallationRepresentative()
                : null,
            'websiteUrl'        => $tbConfig->{Tinebase_Config::WEBSITE_URL},
            GDPR_Config::ENABLE_PUBLIC_PAGES =>  $enablePublicPages,
            'branding'          => [
                'logo'              => Tinebase_Core::getLogo(),
                'logoContent'       => $logoContent['b'],
                'title'             => $tbConfig->{Tinebase_Config::BRANDING_TITLE},
                'description'       => $tbConfig->{Tinebase_Config::BRANDING_DESCRIPTION},
                'weburl'            => $tbConfig->{Tinebase_Config::BRANDING_WEBURL},
            ],
            'installation'      => [
                'logo'              => Tinebase_Core::getLogo('i'),
                'logoContent'       => $logoContent['i'],
                'weburl'            => $tbConfig->{Tinebase_Config::WEBSITE_URL},
            ],
            'user'              => [
                'account'           => $account,
                'contact'           => $contact,
                'locale'            => Tinebase_Core::getLocale(),
                'timezone'          => Tinebase_Core::getUserTimezone(),
            ],
            'currencySymbol'    => Tinebase_Core::getDefaultCurrencySymbol(),
        ];

        $this->_twigEnvironment->addGlobal('app', $globals);
    }

    public static function getTemplateContent(string $path, string $locale):  ?Tinebase_Model_TwigTemplate
    {
        $path = ltrim($path, '/');
        $filename = basename($path);
        $baseDir = dirname($path);
        $tineRoot = dirname(__DIR__) . '/';

        $localeParts = explode('_', $locale);
        $language = $localeParts[0] ?? '';

        // de_DE
        // first check de_DE dir and if nothing is found check de dir fallback to given path else
        // Check paths in order of specificity:
        // 1. Full locale (e.g., de_DE/file.txt)
        // 2. Language only (e.g., de/file.txt)
        // 3. Original path (baseDir/file.txt)
        $possiblePaths = array_merge(
            [$baseDir . '/' . $locale],
            $language && $language !== $locale ? [$baseDir . '/' . $language] : [],
            [$baseDir]
        );
        // Return the first existing path
        foreach ($possiblePaths as $possiblePath) {
            $pathToTest = $possiblePath . '/' . $filename;
            try {
                $twigTmpl = Tinebase_Controller_TwigTemplate::getInstance()->getByPath($pathToTest, skipAcl: true);
            } catch (Zend_Db_Exception $zde) {
                // db might not be ready / tine not installed / not updated yet
                $twigTmpl = null;
            }
            if ($twigTmpl) {
                return $twigTmpl;
            } elseif (file_exists($tineRoot . $pathToTest)) {
                return new Tinebase_Model_TwigTemplate([
                    Tinebase_Model_TwigTemplate::FLD_PATH => $pathToTest,
                    Tinebase_Model_TwigTemplate::FLD_TWIG_TEMPLATE => file_get_contents($tineRoot . $pathToTest),
                    'last_modified_time' => ($mtime = filemtime($tineRoot . $pathToTest))
                        ? new Tinebase_DateTime($mtime)
                        : Tinebase_DateTime::now()->subSecond(1),
                ], true);
            }
        }
        return null;
    }

    /**
     * checks that a (e.g. client supplied) template path points to an existing twig template (db or file) of the
     *  tine root and not to any other file the twig filesystem loader could load (e.g. config.inc.php)
     *
     * @param string|null $path
     * @param string|null $requiredPrefix e.g. 'Felamimail/views/emails/vacation/'
     * @return bool
     */
    public static function isValidTemplatePath(?string $path, ?string $requiredPrefix = null): bool
    {
        if (empty($path)
            || !str_ends_with($path, '.twig')
            || str_starts_with($path, '/')
            || str_contains($path, '..')
            || str_contains($path, '\\')
            || str_contains($path, "\0")
            || (null !== $requiredPrefix && !str_starts_with($path, $requiredPrefix))
        ) {
            return false;
        }

        return null !== static::getTemplateContent($path, (string)Tinebase_Core::getLocale());
    }

    /**
     * renders a user defined template (e.g. a text with placeholders) in a restricted sandbox:
     *  - only a few tags, filters and functions, no methods / properties of objects
     *  - no access to the globals: they contain records, which twig accesses like arrays (ArrayAccess) - that is not
     *    covered by the sandbox policy. so the context should only contain arrays / scalars, too.
     *  - no cache (don't fill it with compiled user templates)
     *  - texts without twig syntax are returned as they are (only line endings normalized, like twig does)
     *
     * @param string $template
     * @param array $context
     * @param Zend_Locale|null $locale
     * @param Zend_Translate|null $translate
     * @return string
     * @throws \Twig\Error\Error if the template is invalid or uses something that is not allowed
     */
    public static function renderUserTemplate(
        string $template,
        array $context,
        ?Zend_Locale $locale = null,
        ?Zend_Translate $translate = null
    ): string {
        $template = str_replace(["\r\n", "\r"], "\n", $template);
        if (!str_contains($template, '{{') && !str_contains($template, '{%') && !str_contains($template, '{#')) {
            return $template;
        }

        $locale ??= Tinebase_Core::getLocale();
        $twig = new self($locale, $translate ?? Tinebase_Translation::getTranslation(), [
            self::TWIG_LOADER => new \Twig\Loader\ArrayLoader(['userTemplate' => $template]),
            self::TWIG_CACHE => false,
        ]);

        /** @var \Twig\Extension\SandboxExtension $sandbox */
        $sandbox = $twig->getEnvironment()->getExtension(\Twig\Extension\SandboxExtension::class);
        $sandbox->setSecurityPolicy(
            new \Twig\Sandbox\SecurityPolicy(
                ['if'],
                ['escape', 'e', 'raw', 'default', 'format', 'upper', 'lower', 'trim', 'nl2br', 'localizeddate'],
                [],
                [],
                ['dateFormat']
            )
        );

        // the context takes precedence over the globals
        foreach (array_keys($twig->getEnvironment()->getGlobals()) as $global) {
            if (!array_key_exists($global, $context)) {
                $context[$global] = null;
            }
        }

        return $twig->load('userTemplate', $locale)->render($context);
    }

    /**
     * @param string $_filename
     * @param Zend_Locale $locale
     *
     *  directory structure
     *    some.twig          <-- default (en), taken if nothing else matches
     *    de_DE/some.twig    <-- exact match for de_DE
     *    de/some.twig       <-- matches de_AT for example
     * @return Twig\TemplateWrapper
     */
    public function load($_filename, ?\Zend_Locale $locale = null)
    {
        Tinebase_Twig_TineLoader::$locale = $locale;

        return $this->_twigEnvironment->load($_filename);
    }

    /**
     * @param Twig_LoaderInterface $loader
     */
    public function addLoader(Twig_LoaderInterface $loader)
    {
        /** @noinspection PhpUndefinedMethodInspection */
        $this->_twigEnvironment->getLoader()->addLoader($loader);
    }

    /**
     * @return Twig_Environment
     */
    public function getEnvironment()
    {
        return $this->_twigEnvironment;
    }

    public function getTemplateContext(): ?string
    {
        return $this->_templateContext;
    }

    /**
     * twig function renderMarkdown(): markdown text for the template context - unknown context: unaltered
     *
     * docx: headings (setext), bullet / numbered lists, block quotes, bold, italic, underlined (<u>) and strikethrough,
     * see Tinebase_Export_Richtext_DocxMarkdown
     *
     * @param bool|null $breaks a single line break is a line break - null: the installation setting, see
     *                          Tinebase_Markdown::hasBreaks() (renderMarkdownField() knows model and field)
     */
    public function renderMarkdown(?string $markdown, ?bool $breaks = null): ?string
    {
        if (null === $markdown || self::TEMPLATE_CONTEXT_DOCX !== $this->_templateContext) {
            return $markdown;
        }
        return Tinebase_Export_Richtext_DocxMarkdown::toMarkedText(
            $markdown,
            $breaks ?? Tinebase_Markdown::hasBreaks()
        );
    }

    /**
     * twig function renderMarkdownField(): the markdown field of a record, like renderMarkdown() - with the line breaks
     * of the field (see Tinebase_Markdown::hasBreaks())
     *
     * @param Tinebase_Record_Interface|array|null $record
     * @param string|null $modelName the model of the record, if it is an array
     */
    public function renderMarkdownField($record, string $field, ?string $modelName = null): ?string
    {
        if ($record instanceof Tinebase_Record_Interface) {
            $modelName = get_class($record);
            $markdown = $record->{$field};
        } else {
            $markdown = is_array($record) ? ($record[$field] ?? null) : null;
        }
        return $this->renderMarkdown(
            null === $markdown ? null : (string) $markdown,
            Tinebase_Markdown::hasBreaks($modelName, $field)
        );
    }

    /**
     * adds twig function to the twig environment to be used in the templates
     */
    protected function _addTwigFunctions()
    {
        $this->_twigEnvironment->addFunction(new Twig_SimpleFunction('config', function ($key, $app = 'Tinebase') {
            $result = null;
            $config = Tinebase_Config_Abstract::factory($app);
            $isAppInstalled = Tinebase_Application::getInstance()->isInstalled($app, true);

            if ($config && $isAppInstalled) {
                $definition = $config->getProperties()[$key];
                if (isset($definition['clientRegistryInclude']) && $definition['clientRegistryInclude'] === true ||
                    isset($definition['exposeToTemplate']) && $definition['exposeToTemplate'] === true
                ) {
                    try {
                        $result = Tinebase_Config::resolveRecordValue($config->{$key}, $definition);
                    } catch (Exception $e) {
                        Tinebase_Exception::log($e);
                    }
                }
            }

            return $result;
        }));

        $locale = $this->_locale;
        $translate = $this->_translate;

        $n = new NumberFormatter($this->_locale->toString(), NumberFormatter::DECIMAL);
        /** @var \Twig\Extension\CoreExtension $extension */
        $extension = $this->_twigEnvironment->getExtension(\Twig\Extension\CoreExtension::class);
        $extension->setNumberFormat(0,
            $n->getSymbol(NumberFormatter::DECIMAL_SEPARATOR_SYMBOL),
            $n->getSymbol(NumberFormatter::GROUPING_SEPARATOR_SYMBOL));

        $this->_twigEnvironment->addFilter(new Twig_SimpleFilter('removeSpace', fn($str) => str_replace(' ', '', (string)$str)));
        $this->_twigEnvironment->addFilter(new Twig_SimpleFilter('transliterate', fn($str) => iconv('UTF-8', 'ASCII//TRANSLIT', transliterator_transliterate('de-ASCII', (string) $str))));
        $this->_twigEnvironment->addFilter(new Twig_SimpleFilter('toRomanNumber', fn($str) => (new NumberFormatter('@numbers=roman', NumberFormatter::DECIMAL))->format(intval($str))));
        $this->_twigEnvironment->addFilter(new Twig_SimpleFilter('accountLoginChars', fn($str) => preg_replace('/[^\w\-_.@\d+]/u', '', $str)));
        $this->_twigEnvironment->addFilter(new Twig_SimpleFilter('preg_replace', fn($subject, $pattern, $replacement, int $limit=-1, ?int $count=null) => preg_replace($pattern, $replacement, $subject, $limit, $count)));

        $this->_twigEnvironment->addFunction(new Twig_SimpleFunction('translate',
            function ($str) use($locale, $translate) {
                $translatedStr = $translate->translate($str, $locale);
                if ($translatedStr == $str) {
                    $translatedStr = Tinebase_Translation::getTranslation('Tinebase', $locale)->translate($str, $locale);
                }

                return $translatedStr;
            }));
        $this->_twigEnvironment->addFunction(new Twig_SimpleFunction('_',
            function ($str) use($locale, $translate) {
                $translatedStr = $translate->translate($str, $locale);
                if ($translatedStr == $str) {
                    $TBTranslatedStr = Tinebase_Translation::getTranslation('Tinebase', $locale)->translate($str, $locale);
                    if (!empty($TBTranslatedStr)) {
                        $translatedStr = $TBTranslatedStr;
                    }
                }

                return $translatedStr;
            }));
        $this->_twigEnvironment->addFunction(new Twig_SimpleFunction('ngettext',
            function ($singular, $plural, $number) use($locale, $translate) {
                $translatedStr =  $translate->plural($singular, $plural, $number, $locale);
                if (in_array($translatedStr, [$singular, $plural])) {
                    $translatedStr = Tinebase_Translation::getTranslation('Tinebase', $locale)->plural($singular, $plural, $number, $locale);
                }

                return $translatedStr;
            }));
        $this->_twigEnvironment->addFunction(new Twig_SimpleFunction('addNewLine',
            fn($str) => (is_scalar($str) && strlen((string)$str) > 0) ? $str . "\n" : $str));
        $this->_twigEnvironment->addFunction(new Twig_SimpleFunction('dateFormat', function ($date, $format) {
            if (!$date) return '';
            if (!($date instanceof DateTime)) {
                $date = new Tinebase_DateTime($date, Tinebase_Core::getUserTimezone());
            }
            return Tinebase_Translation::dateToStringInTzAndLocaleFormat($date, null, $this->_locale, $format);
        }));
        $this->_twigEnvironment->addFunction(new \Twig\TwigFunction('getSize', function ($byte, $force_unit = null) {
            $result = Tinebase_Helper::formatBytes($byte, $force_unit);
            return $result;
        }));

        $staticData = [];
        $this->_twigEnvironment->addFunction(new Twig_SimpleFunction('setStaticData', function ($key, $data) use(&$staticData) {
            $staticData[$key] = $data;
        }));
        $this->_twigEnvironment->addFunction(new Twig_SimpleFunction('getStaticData', function ($key) use(&$staticData) {
            return isset($staticData[$key]) ? ($staticData[$key] ?: null) : null;
        }));

        $this->_twigEnvironment->addFunction(new Twig_SimpleFunction('relationTranslateModel', function ($model) {
            if (!$model || !class_exists($model)) return $model;
            return $model::getRecordName();
        }));
        $this->_twigEnvironment->addFunction(new Twig_SimpleFunction('keyField', function ($appName, $keyFieldName, $key, $locale = null) {
            $config = Tinebase_Config::getAppConfig($appName)->$keyFieldName;
            $keyFieldRecord = ($config && $config->records instanceof Tinebase_Record_RecordSet && is_string($key))
                ? $config->records->getById($key)
                : false;

            $locale = Tinebase_Translation::getLocale($locale ?? Tinebase_Core::getLocale());
            
            $translation = Tinebase_Translation::getTranslation($appName, $locale);
            return $keyFieldRecord ? $translation->translate($keyFieldRecord->value) : $key;
        }));
        $this->_twigEnvironment->addFunction(new Twig_SimpleFunction('renderTags', function ($tags) {
            if (!($tags instanceof Tinebase_Record_RecordSet)) {
                return '';   
            }
            
            return implode(', ', $tags->getTitle());
        }));
        $this->_twigEnvironment->addFunction(new \Twig\TwigFunction(
            'renderMarkdown',
            fn(?string $markdown, ?bool $breaks = null) => $this->renderMarkdown($markdown, $breaks)
        ));
        $this->_twigEnvironment->addFunction(new \Twig\TwigFunction(
            'renderMarkdownField',
            fn($record, string $field, ?string $modelName = null) =>
                $this->renderMarkdownField($record, $field, $modelName)
        ));
        $this->_twigEnvironment->addFunction(new \Twig\TwigFunction('renderModel', fn($modelName) => $modelName::getConfiguration()->recordName));
        $this->_twigEnvironment->addFunction(new \Twig\TwigFunction('renderTitle', function ($record, $modelName) {
            if (! $record instanceof Tinebase_Record_Interface) {
                $record = new $modelName($record);
            }
            return $record->getTitle();
        }));
        $this->_twigEnvironment->addFunction(new Twig_SimpleFunction('findBySubProperty',
            fn($records, $property, $subProperty, $value) => $records instanceof Tinebase_Record_RecordSet ?
                $records->find(fn($record) => $record->{$property} instanceof Tinebase_Record_Interface &&
                    $record->{$property}->{$subProperty} === $value, null) : null));
        $this->_twigEnvironment->addFunction(new Twig_SimpleFunction('filterBySubProperty',
            fn($records, $property, $subProperty, $value) => $records instanceof Tinebase_Record_RecordSet ?
                $records->filter(fn($record) => $record->{$property} instanceof Tinebase_Record_Interface &&
                    $record->{$property}->{$subProperty} === $value, null) : null));
        $this->_twigEnvironment->addFunction(new Twig_SimpleFunction('formatMessage',
            fn(string $msg, array $data) => msgfmt_format_message((string)$locale, $translate->translate($msg, $locale), $data)));
        $this->_twigEnvironment->addFunction(new Twig_SimpleFunction('getCountryByCode',
            fn($code) => Tinebase_Translation::getCountryNameByRegionCode($code, $locale) ?: $code));
        $this->_twigEnvironment->addFunction(new Twig_SimpleFunction('sanitizeFileName',
            function($string) {
                return Tinebase_Model_Tree_Node::sanitizeName($string);
            }));
        $this->_twigEnvironment->addFunction(new \Twig\TwigFunction('localizeString', function ($records, $locale = null) {
            $locale = Tinebase_Translation::getLocale($locale ?? Tinebase_Core::getLocale());
            $language = $locale->getLanguage();

            if (is_array($records)) {
                // Find by language in plain array
                $record = array_filter($records, fn($r) =>
                    (is_array($r) ? $r[Tinebase_Record_PropertyLocalization::FLD_LANGUAGE] ?? null
                        : $r->{Tinebase_Record_PropertyLocalization::FLD_LANGUAGE} ?? null) === $language
                );
                $record = array_values($record)[0] ?? null;

                // Fallback to 'en'
                if (!$record) {
                    $record = array_filter($records, fn($r) =>
                        (is_array($r) ? $r[Tinebase_Record_PropertyLocalization::FLD_LANGUAGE] ?? null
                            : $r->{Tinebase_Record_PropertyLocalization::FLD_LANGUAGE} ?? null) === 'en'
                    );
                    $record = array_values($record)[0] ?? null;
                }

                if (!$record) {
                    return '';
                }

                return $record[Tinebase_Record_PropertyLocalization::FLD_TEXT] ?? '';
            }

            $record = $records?->find(Tinebase_Record_PropertyLocalization::FLD_LANGUAGE, $language);

            if (!$record) {
                $record = $records?->find(Tinebase_Record_PropertyLocalization::FLD_LANGUAGE, 'en');
            }

            return $record ? $record->{Tinebase_Record_PropertyLocalization::FLD_TEXT} : '';
        }));
        $this->_twigEnvironment->addFunction(new \Twig\TwigFunction('getMimeIconCls', function ($node) {
            // Map MIME types to icon filenames
            $nodeType = $node['type'];
            if ($nodeType === 'folder') {
                return "mime-icon-folder";
            } else {
                $mimeType = $node['contenttype'];
                $result = 'mime-icon-file mime-content-type-' . preg_replace('/\/.*$/', '', $mimeType) .
                    ' mime-suffix-' . (preg_match('/\+/', $mimeType) ? preg_replace('/^.*\+/', '', $mimeType) : 'none') .
                    ' mime-type-' . str_replace(
                        ['/', '.', '+'],
                        ['-slash-', '-dot-', '-plus-'],
                        $mimeType
                    );
                return $result;
            }
        }));
        // fixme: we get gdpr unknown jsinclud function error
        $this->_twigEnvironment->addFunction(new Twig_SimpleFunction('jsInclude', function ($file) {
            $fileMap = Tinebase_Frontend_Http_SinglePageApplication::getAssetsMap();
            if (isset($fileMap[$file]['js'])) {
                $file = $fileMap[$file]['js'];
            } else {
                $file .= (strpos($file, '?') ? '&' : '?') . 'version=' . Tinebase_Frontend_Http_SinglePageApplication::getAssetHash();
            }

            $baseUrl = Tinebase_Core::getUrl(
                Tinebase_Core::GET_URL_NO_PROTO,
                Tinebase_Config::getInstance()->get(Tinebase_Config::TINE20_URL_USEFORJSCLIENT)
            );

            if (defined('TINE20_BUILDTYPE') && TINE20_BUILDTYPE === Tinebase_Config::BUILD_TYPE_DEBUG) {
                $file = preg_replace('/\.js$/', '.debug.js', $file);
            }

            return '<script type="text/javascript" src="'/* . $baseUrl . '/'*/ . $file .'"></script>';
        }, ['is_safe' => ['all']]));
    }

    public function addExtension(Twig_ExtensionInterface $extension)
    {
        $this->_twigEnvironment->addExtension($extension);
    }
}
