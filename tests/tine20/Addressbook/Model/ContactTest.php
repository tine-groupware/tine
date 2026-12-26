<?php
/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Addressbook
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2019 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

/**
 * Test class for Addressbook_Model_Contact
 *
 * @package     Addressbook
 */
class Addressbook_Model_ContactTest extends TestCase
{
    public function testNormalizeTelephoneNumber()
    {
        static::assertSame('+4940234556', Addressbook_Model_Contact::normalizeTelephoneNum('(040) 2345,,56'));
        static::assertSame('+4940234556', Addressbook_Model_Contact::normalizeTelephoneNum('(040) 2345 -56'));
        static::assertSame('+4940234556', Addressbook_Model_Contact::normalizeTelephoneNum('(040) 2345 /s56'));
        static::assertSame('+4940234556', Addressbook_Model_Contact::normalizeTelephoneNum('(040) 2345 s56'));
        static::assertSame('+4940234556', Addressbook_Model_Contact::normalizeTelephoneNum('(040) 2345 #56'));
        static::assertSame('+4940234556', Addressbook_Model_Contact::normalizeTelephoneNum('(040) 2345 #s56'));
        static::assertSame('+4940234556', Addressbook_Model_Contact::normalizeTelephoneNum('+49(0)40 234556'));

        static::assertSame('+4440234556', Addressbook_Model_Contact::normalizeTelephoneNum('+44 (40) 2345 -56'));
        static::assertSame('+4440234556', Addressbook_Model_Contact::normalizeTelephoneNum('+44 (40) 2345 /s56'));
        static::assertSame('+4440234556', Addressbook_Model_Contact::normalizeTelephoneNum('0044 (40) 2345 s56'));
        static::assertSame('+4440234556', Addressbook_Model_Contact::normalizeTelephoneNum('0044(40) 2345 #56'));
        static::assertSame('+4440234556', Addressbook_Model_Contact::normalizeTelephoneNum('0044 (40) 2345 #s56'));
    }

    /**
     * the email / phone / address field lists are static properties of Addressbook_Model_Contact, which subclasses
     * (e.g. EventManager_Model_Register_Contact) share. Tinebase_Core::setUser() resets all models created so far:
     * the reset of the subclass after the contact emptied the lists, and its rebuild doesn't fill them (only the model
     * config hook of the contact does). getEmailFields() then fell back to plain strings, and isPrivateEmail() failed
     * with "Cannot access offset of type string on string" (e.g. Felamimail getMessage, recipient tokens)
     */
    public function testResetOfSubclassKeepsTheFieldLists(): void
    {
        if (!Tinebase_Application::getInstance()->isInstalled('EventManager')) {
            static::markTestSkipped('needs the subclass EventManager_Model_Register_Contact');
        }
        // the order of Tinebase_ModelConfiguration::resetAllCreatedModels(): the contact first, then the subclass
        Addressbook_Model_Contact::getConfiguration();
        EventManager_Model_Register_Contact::getConfiguration();
        Tinebase_ModelConfiguration::resetAllCreatedModels();

        static::assertInstanceOf(
            Addressbook_Model_ContactProperties_Definition::class,
            Addressbook_Model_Contact::getEmailFields()['email_home'] ?? null,
            'the email fields of the contact have to be the property definitions'
        );
        $contact = new Addressbook_Model_Contact(['email_home' => 'home@mail.test'], true);
        static::assertTrue($contact->isPrivateEmail('home@mail.test', 'email_home'));
    }

    public function testGetEmailField() {
        $contact = new Addressbook_Model_Contact([
            'email' => 'email@mail.test',
            'email_home' => 'email_home@mail.test',
        ]);

        $this->assertEquals('email_home', $contact->getEmailField('email_home@mail.test'));
        $this->assertNull($contact->getEmailField('notInContact@mail.test'));
    }

    /**
     * the full name is text (its template must not escape html): it is escaped where it is shown
     */
    public function testFullNameIsNotEscaped(): void
    {
        $contact = new Addressbook_Model_Contact([
            'n_given' => "Conan",
            'n_family' => "O'Brien <x>",
        ], true);
        static::assertSame("Conan O'Brien <x>", $contact->n_fn);

        $company = new Addressbook_Model_Contact(['org_name' => 'Müller & Co'], true);
        static::assertSame('Müller & Co', $company->n_fn);
    }
}
