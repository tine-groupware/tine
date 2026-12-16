<?php declare(strict_types=1);
/**
 * tine
 *
 * @package     Sales
 * @subpackage  Model
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2025-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

class Sales_Model_EDocument_VATProcedure extends Tinebase_Config_KeyFieldRecord
{
    public const MODEL_NAME_PART = 'EDocument_VATProcedure';
    public const FLD_UNTDID_5305 = 'untdid_5305';
    public const FLD_VATEX = 'vatex';

    /**
     * the note printed on the documents (exports) of the procedure, per language: ['de' => '...', 'en' => '...'] - may
     * contain the placeholder { vatid } (VAT ID of the customer), see Sales_Export_Document
     */
    public const FLD_DOCUMENT_NOTE = 'document_note';

    /**
     * fields with arrays as value (json in the config)
     */
    protected const ARRAY_FIELDS = [self::FLD_VATEX, self::FLD_DOCUMENT_NOTE];

    protected $_additionalValidators = [
        self::FLD_UNTDID_5305   => ['allowEmpty' => true ],
        self::FLD_VATEX         => ['allowEmpty' => true ],
        self::FLD_DOCUMENT_NOTE => ['allowEmpty' => true ],
    ];

    /**
     * @param string $lang language of the document
     * @param string|null $defaultLang the note in this language if there is none in $lang
     * @return string|null the note printed on the documents of the procedure
     */
    public function getDocumentNote(string $lang, ?string $defaultLang = null): ?string
    {
        $notes = $this->{self::FLD_DOCUMENT_NOTE};
        if (is_string($notes)) {
            $notes = json_decode($notes, true);
        }
        if (!is_array($notes)) {
            return null;
        }
        $note = $notes[$lang] ?? (null !== $defaultLang ? ($notes[$defaultLang] ?? null) : null);
        return is_string($note) && '' !== trim($note) ? $note : null;
    }

    public function runConvertToRecord()
    {
        parent::runConvertToRecord();
        $this->_decodeArrayFields();
    }

    public function runConvertToData()
    {
        parent::runConvertToData();
        foreach (self::ARRAY_FIELDS as $field) {
            if (is_array($this->{$field})) {
                $this->{$field} = json_encode($this->{$field});
            }
        }
    }

    public function setFromArray(array &$_data)
    {
        parent::setFromArray($_data);
        $this->_decodeArrayFields();
    }

    public function toArray($_recursive = TRUE)
    {
        $result = parent::toArray($_recursive);
        foreach (self::ARRAY_FIELDS as $field) {
            if (is_array($result[$field] ?? null)) {
                $result[$field] = json_encode($result[$field]);
            }
        }
        return $result;
    }

    protected function _decodeArrayFields(): void
    {
        foreach (self::ARRAY_FIELDS as $field) {
            if (is_string($this->{$field}) && is_array($decoded = json_decode($this->{$field}, true))) {
                $this->{$field} = $decoded;
            }
        }
    }
}
