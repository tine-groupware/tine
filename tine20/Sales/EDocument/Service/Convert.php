<?php declare(strict_types=1);
/**
 * Tine 2.0
 *
 * @package     Sales
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 * @copyright   Copyright (c) 2025-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */

class Sales_EDocument_Service_Convert
{
    public function embedZugPferd(string $pdf, string $cii): string
    {
        $client = new Zend_Http_Client(rtrim(Sales_Config::getInstance()->{Sales_Config::EDOCUMENT}->{Sales_Config::EDOCUMENT_SVC_BASE_URL}, '/') . '/embedZugpferd');
        if (null !== static::$zendHttpClientAdapter) {
            $client->setAdapter(static::$zendHttpClientAdapter);
        }

        $client->setFileUpload('pdf', 'pdf', $pdf);
        $client->setFileUpload('cii', 'cii', $cii);
        $response = $client->request(Zend_Http_Client::POST);

        if ($response->getStatus() !== 200) {
            throw new Tinebase_Exception_Backend('edocument embedZugPferd service failed with: ' . $response->getStatus());
        }

        return $response->getBody();
    }

    public function convertUblToCii(string $ubl): string
    {
        $client = new Zend_Http_Client(rtrim(Sales_Config::getInstance()->{Sales_Config::EDOCUMENT}->{Sales_Config::EDOCUMENT_SVC_BASE_URL}, '/') . '/ublCii');
        if (null !== static::$zendHttpClientAdapter) {
            $client->setAdapter(static::$zendHttpClientAdapter);
        }

        $client->setRawData($ubl);
        $response = $client->request(Zend_Http_Client::POST);

        if ($response->getStatus() !== 200) {
            throw new Tinebase_Exception_Backend('edocument ublCii service failed with: ' . $response->getStatus());
        }

        return $this->_removeSepaSchemeIdentifiers($response->getBody());
    }

    /**
     * the SEPA creditor identifier (BT-90, UBL: party identification with schemeID SEPA) becomes
     * ram:CreditorReferenceID only for a direct debit (cac:PaymentMandate). Otherwise the conversion keeps it as
     * identifier of the seller (or payee) with schemeID SEPA, which is no ISO 6523 ICD (BR-CL-10). Without direct debit
     * BT-90 has no place in EN 16931 (it belongs to BG-19 DIRECT DEBIT): it is removed.
     */
    protected function _removeSepaSchemeIdentifiers(string $cii): string
    {
        $doc = new DOMDocument();
        if (!$doc->loadXML($cii)) {
            throw new Tinebase_Exception_Backend('edocument ublCii service returned no valid xml');
        }
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace(
            'ram',
            'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100'
        );
        $nodes = iterator_to_array($xpath->query('//ram:SellerTradeParty/ram:GlobalID[@schemeID="SEPA"]'
            . ' | //ram:PayeeTradeParty/ram:GlobalID[@schemeID="SEPA"]'));
        if (!$nodes) {
            return $cii;
        }
        foreach ($nodes as $node) {
            $node->parentNode->removeChild($node);
        }
        return $doc->saveXML();
    }

    public function convertUbl(string $ubl): string
    {
        $client = new Zend_Http_Client(rtrim(Sales_Config::getInstance()->{Sales_Config::EDOCUMENT}->{Sales_Config::EDOCUMENT_SVC_BASE_URL}, '/') . '/ublXr');
        if (null !== static::$zendHttpClientAdapter) {
            $client->setAdapter(static::$zendHttpClientAdapter);
        }

        $client->setRawData($ubl);
        $response = $client->request(Zend_Http_Client::POST);

        if ($response->getStatus() !== 200) {
            throw new Tinebase_Exception_Backend('edocument ublXr service failed with: ' . $response->getStatus());
        }

        return $response->getBody();
    }

    public function convertCii(string $ubl): string
    {
        $client = new Zend_Http_Client(rtrim(Sales_Config::getInstance()->{Sales_Config::EDOCUMENT}->{Sales_Config::EDOCUMENT_SVC_BASE_URL}, '/') . '/ciiXr');
        if (null !== static::$zendHttpClientAdapter) {
            $client->setAdapter(static::$zendHttpClientAdapter);
        }

        $client->setRawData($ubl);
        $response = $client->request(Zend_Http_Client::POST);

        if ($response->getStatus() !== 200) {
            throw new Tinebase_Exception_Backend('edocument ciiXr service failed with: ' . $response->getStatus());
        }

        return $response->getBody();
    }

    public static $zendHttpClientAdapter = null;
}