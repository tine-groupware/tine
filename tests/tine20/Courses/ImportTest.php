<?php declare(strict_types=1);
/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Courses
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2023-2024 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

/**
 * Test class for Courses_Import_...
 */
class Courses_ImportTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);

        // clean up after other tests :-/
        Courses_Config::getInstance()->internet_group = null;
        Courses_Config::getInstance()->internet_group_filtered = null;
        Courses_Controller_Course::destroyInstance();
    }

    public function tearDown(): void
    {
        Tinebase_Config::getInstance()->set(Tinebase_Config::ACCOUNT_TWIG, [
            Tinebase_Config::ACCOUNT_TWIG_LOGIN => '{{ account.accountFirstName|transliterate|removeSpace|accountLoginChars|trim[0:1]|lower }}{{ account.accountLastName|transliterate|removeSpace|accountLoginChars|lower }}',
        ]);

        parent::tearDown();
    }

    protected function _setupDepartments()
    {
        $arr = [
            'bfs' => ['kas', 'mwp', 'sc'],
            'bs' => ['av', 'dp', 'fo', 'kd', 'meg', 'mf', 'mk', 'mkh'],
            'bv' => ['avm', 'avu', 'va'],
            'os' => ['bos', 'fos'],
            'sonst' => null,
            'test' => ['tst']
        ];
        Courses_Config::getInstance()->{Courses_Config::COURSE_DEPARTMENT_MAPPING} = $arr;
        foreach ($arr as $dep => $conf) {
            Tinebase_Department::getInstance()->create(new Tinebase_Model_Department(['name' => $dep]));
        }
    }

    public function testDivisImport()
    {
        $this->_skipIfLDAPBackend('FIXME email user sql connection timeout...');

        $this->_setupDepartments();

        Tinebase_Config::getInstance()->set(Tinebase_Config::ACCOUNT_TWIG, [
            Tinebase_Config::ACCOUNT_TWIG_LOGIN => '{% if course.name %}{{ course.name }}-{% endif %}{{ account.accountFirstName|transliterate|removeSpace|accountLoginChars|trim[0:1]|lower }}.{{ account.accountLastName|transliterate|removeSpace|accountLoginChars|lower }}',
        ]);

        $fileManager = Filemanager_Controller_Node::getInstance();
        $node = $fileManager->createNodes(['/shared/unittest'], [Tinebase_Model_Tree_FileObject::TYPE_FOLDER])->getFirstRecord();
        file_put_contents('tine20://' . ($path = Tinebase_FileSystem::getInstance()->getPathOfNode($node->getId(), true))
            . '/import.csv',
<<<CSV
Nachname;Nachname Kurzform;Vorname;Rufname;Geburtsdatum;Geschlecht;Kürzel;Schulen;Stammschule;Schulform;Jahrgangsstufe;Benutzerkennung;Weitere E-Mail-Adressen;E-Mail-Aliasse;Klassen (aktiv);Klassen (aktiv) interner Gruppenname;Klassen (alle);Klassen (alle) interner Gruppenname;Angebote;Manuelle Gruppen;Status;Rolle;Quelle;Interne ID;Export ID;Kurze ID;Gültig ab;Gültig bis;Löschdatum
Kessler;;Mara Lou;;12.04.2007;Keine Angabe;;bs17;bs17;;;;;;bos32;bs17-bos32-Klasse-2024/2025;;;;;Aktiv;Lernende;DiViS;7ea64373-087d-4e0a-a742-6a188aaeb126;;000000042567;01.08.2024;31.07.2025;28.01.2026
Albers;;Nora;;09.04.2001;Keine Angabe;;bs17;bs17;;;;;;av31;bs17-av31-Klasse-2024/2025;;;;bs17-4. Halbjahr DMP 2.Hj-Angebot-2025/2026,bs17-av31 LF#10.0987 2.Hj-Angebot-2025/2026,bs17-av31 LF#07.0987 2.Hj-Angebot-2025/2026,bs17-av31 SuK 2.Hj-Angebot-2025/2026,bs17-av31 WuG 2.Hj-Angebot-2025/2026,bs17-av31 FachE 2.Hj-Angebot-2025/2026,bs17-av31 PC 2.Hj-Angebot-2025/2026,bs17-av31 LF#11.0987 2.Hj-Angebot-2025/2026,bs17-av31 LF#05.0987 2.Hj-Angebot-2025/2026,bs17-av31 LF#06.0987 2.Hj-Angebot-2025/2026;Aktiv;Lernende;DiViS;d1f5f9fe-d5c9-4f02-853f-e41ada4e813f;;000000068843;01.08.2023;31.01.2026;31.07.2026
Fiedler;;Tim;;16.03.2003;Keine Angabe;;bs17;bs17;;;;;;;;;;;;;tim.fiedler@bs17.example.org;tim.fiedler@bs17.example.org;Inaktiv;Lernende;DiViS;4d3c23d4-4d51-419c-b336-1baf2e573d21;;000000070506;01.08.2023;30.01.2025;30.07.2025
Hagen;;Lukas;Lukas;09.10.1999;Keine Angabe;;bs17;bs17;;;;;;avm31;bs17-avm31-Klasse-2024/2025;;;;bs17-avm31 LF#03.1222 1.Hj-Angebot-2024/2025,bs17-avm31 GeBe 1.Hj-Angebot-2024/2025,bs17-avm31 LF#01.1222 1.Hj-Angebot-2024/2025,bs17-avm31 SuK 1.Hj-Angebot-2024/2025,bs17-avm31 Ma 1.Hj-Angebot-2024/2025,bs17-avm31 WuLD 1.Hj-Angebot-2024/2025,bs17-avm31 LF#02.1222 1.Hj-Angebot-2024/2025,bs17-avm31 FachE 1.Hj-Angebot-2024/2025,bs17-avm31 LF#04.1222 1.Hj-Angebot-2024/2025;Aktiv;Lernende;DiViS;2755c581-2f55-4fa9-ad6a-d11dc7f5d039;;000000035484;01.02.2023;31.07.2025;28.01.2026
Petersen;;Jan;;27.11.2004;Keine Angabe;;bs17;bs17;;;;;;avm33;bs17-avm33-Klasse-2024/2025;;;;bs17-avm33 LF#02.1222 1.Hj-Angebot-2024/2025,bs17-avm33 WuLD 1.Hj-Angebot-2024/2025,bs17-avm33 SuK 1.Hj-Angebot-2024/2025,bs17-avm33 LF#01.1222 1.Hj-Angebot-2024/2025,bs17-avm33 LF#04.1222 1.Hj-Angebot-2024/2025,bs17-avm33 Ma 1.Hj-Angebot-2024/2025,bs17-#mint-Angebot-2024/2025,bs17-avm33 GeBe 1.Hj-Angebot-2024/2025,bs17-avm33 LF#03.1222 1.Hj-Angebot-2024/2025,bs17-avm33 FachE 1.Hj-Angebot-2024/2025;Aktiv;Lernende;DiViS;64afaef5-cbff-4465-9add-a2ece79eecbd;;000000027956;01.08.2022;31.07.2025;28.01.2026
Ruland;;Clara;;08.09.2006;Keine Angabe;;bs17;bs17;;;;;;mk44;bs17-mk44-Klasse-2024/2025;;;;bs17-mk44 LF#01 Ausbildungsbetrieb-Angebot-2024/2025,bs17-mk44 LF#12.0995 2.Hj-Angebot-2025/2026,bs17-mk44 LF#07 Komm Instrumente I-Angebot-2025/2026,bs17-mk4 SuK Ha 1.+2.Hj-Angebot-2025/2026,bs17-mk44 LF#06 Marketingprojekt-Angebot-2025/2026,bs17-mk44 LF#02 Rewe-Angebot-2025/2026,bs17-mk44 LF#04 Märkte analysieren-Angebot-2025/2026,bs17-mk44 LF#03 Beschaffung-Angebot-2025/2026,bs17-MK4 1.+2. Hj Video-Angebot-2025/2026;Aktiv;Lernende;DiViS;533e27a0-7064-4dbc-a8d1-3a0f059fb7d2;;000000018293;01.08.2024;31.01.2027;31.07.2027
Sommer;;Felix;Felix;21.08.2001;Keine Angabe;;bs17;bs17;;;;;;avm33;bs17-avm33-Klasse-2024/2025;;;;bs17-avm33 LF#02.1222 1.Hj-Angebot-2024/2025,bs17-avm33 WuLD 1.Hj-Angebot-2024/2025,bs17-avm33 SuK 1.Hj-Angebot-2024/2025,bs17-avm33 LF#01.1222 1.Hj-Angebot-2024/2025,bs17-avm33 LF#04.1222 1.Hj-Angebot-2024/2025,bs17-avm33 Ma 1.Hj-Angebot-2024/2025,bs17-#mint-Angebot-2024/2025,bs17-avm33 GeBe 1.Hj-Angebot-2024/2025,bs17-avm33 LF#03.1222 1.Hj-Angebot-2024/2025,bs17-avm33 FachE 1.Hj-Angebot-2024/2025;Aktiv;Lernende;DiViS;040debcd-4002-4d2a-a93b-3e41a91eec10;;000000028469;01.08.2023;31.07.2025;28.01.2026
Lindner;;Ida;;22.07.2008;Keine Angabe;;bs17;bs17;;;;;;av31;bs17-av31-Klasse-2024/2025;;;;bs17-av31 LF#10.0987 2.Hj-Angebot-2025/2026,bs17-4. Halbjahr VIP 2.Hj-Angebot-2025/2026,bs17-av31 LF#07.0987 2.Hj-Angebot-2025/2026,bs17-av31 SuK 2.Hj-Angebot-2025/2026,bs17-av31 WuG 2.Hj-Angebot-2025/2026,bs17-av31 FachE 2.Hj-Angebot-2025/2026,bs17-av31 PC 2.Hj-Angebot-2025/2026,bs17-av31 LF#11.0987 2.Hj-Angebot-2025/2026,bs17-av31 LF#05.0987 2.Hj-Angebot-2025/2026,bs17-av31 LF#06.0987 2.Hj-Angebot-2025/2026;Aktiv;Lernende;DiViS;d798872c-4b4d-4128-abd3-715b81c57243;;000000061562;01.08.2023;31.01.2026;31.07.2026
Dietz;;Hannes;;23.08.2001;Keine Angabe;;bs17;bs17;;;;;;mk35;bs17-mk35-Klasse-2024/2025;;;;bs17-mk35 LF#07.0995 2.Hj-Angebot-2025/2026,bs17-mk35 LF#05.0995 2.Hj-Angebot-2025/2026,bs17-mk35 LF#11.0995 2.Hj-Angebot-2025/2026,bs17-mk35 FachE 2.Hj-Angebot-2025/2026,bs17-mk35 LF#09.0995 2.Hj-Angebot-2025/2026,bs17-mk35 LF#08.0995 2.Hj-Angebot-2025/2026,bs17-mk35 WuG 2.Hj-Angebot-2025/2026;Aktiv;Lernende;DiViS;9638b38e-770f-4dd5-bc5d-3203e0992569;;000000021022;01.08.2023;31.01.2026;31.07.2026
Vogt;;Emil;;03.11.2007;Keine Angabe;;bs17;bs17;;;;;;sc31;bs17-sc31-Klasse-2024/2025;;;;bs17-sc31 Praktikum-Angebot-2024/2025;Aktiv;Lernende;DiViS;2e0701ea-4e8b-4ae6-a71d-7b75fb672f5a;;000000027815;01.08.2023;31.07.2025;28.01.2026
Möller;;Greta;;03.03.1997;Keine Angabe;;bs17;bs17;;;;;;mf31;bs17-mf31-Klasse-2024/2025;;;;bs17-mf31 MFViP 2.Hj-Angebot-2025/2026,bs17-mf31 LF#11.1024 2.Hj-Angebot-2025/2026,bs17-mf31 WuG 2.Hj-Angebot-2025/2026,bs17-mf31 LF#02.1024 2.Hj-Angebot-2025/2026,bs17-mf31 LF#10.1024 2.Hj-Angebot-2025/2026,bs17-mf31 LF#04.1024 2.Hj-Angebot-2025/2026,bs17-mf31 LF#06.1024 2.Hj-Angebot-2025/2026,bs17-mf31 SuK 2.Hj-Angebot-2025/2026,bs17-mf31 FachE 2.Hj-Angebot-2025/2026,bs17-mf31 LF#08.1024 2.Hj-Angebot-2025/2026,bs17-mf31 LF#05.1024 2.Hj-Angebot-2025/2026,bs17-mf31 LF#09.1024 2.Hj-Angebot-2025/2026,bs17-mf31 LF#07.1024 2.Hj-Angebot-2025/2026;Aktiv;Lernende;DiViS;4c1f3081-2d74-4c54-8eb1-5ece483759bf;;000000018170;01.08.2023;31.07.2026;28.01.2027
Winkler;;Leon;;15.04.2003;Keine Angabe;;bs17;bs17;;;;;;fos50;bs17-fos50-Klasse-2025/2026;;;;;;leon.winkler@bs17.example.org;leon.winkler@bs17.example.org;Inaktiv;Lernende;DiViS;8062ce29-a374-4bf1-b7ad-2851b6495cf4;;000000073894;01.08.2025;31.07.2026;28.01.2027
Roth;;Ole Malte;;17.03.2001;Keine Angabe;;bs17;bs17;;;;;;sc31;bs17-sc31-Klasse-2024/2025;;;;bs17-sc31 Praktikum-Angebot-2024/2025;Aktiv;Lernende;DiViS;00b8c62a-e3d7-4568-8203-df4bcb62d4b4;;000000065757;01.08.2023;31.07.2025;28.01.2026
Kraus;;Johanna Sophie;;04.10.2005;Keine Angabe;;bs17;bs17;;;;;;mk41;bs17-mk41-Klasse-2024/2025;;;;;Aktiv;Lernende;DiViS;691867ca-9954-4f49-bba6-2aa49bf8cc73;;000000038479;01.02.2024;31.01.2026;31.07.2026
Seidel;;Anton;;25.07.1999;Keine Angabe;;bs17;bs17;;;;;;meg34;bs17-meg34-Klasse-2024/2025;;;;;Aktiv;Lernende;DiViS;1bbfb097-8571-45c1-ac58-fcea11fc79e4;;000000054923;01.08.2023;31.07.2026;28.01.2027
Wendler;;Markus;;14.09.1963;Keine Angabe;We;bs17;bs17;;;;;;meg34,meg21;bs17-meg34-Klasse-2024/2025,bs17-meg21-Klasse-2024/2025;;;;bs17-meg21  |  LF 11c-Angebot-2024/2025,bs17-meg21  |  LF 08-Angebot-2024/2025,bs17-meg21  |  LF 12d-Angebot-2024/2025,bs17-meg21  |  LF 13d-Angebot-2024/2025,bs17-meg21 LF#09.0685 1.Hj-Angebot-2024/2025;Aktiv;Lehrkraft;DiViS;0dce1941-4dca-433a-9903-828fc1f5864f;;000000072072;01.11.2006;31.12.2099;30.06.2100
Busch;;Milan;;25.05.2003;Keine Angabe;;bs17;bs17;;;;;;sc33;bs17-sc33-Klasse-2024/2025;;;;bs17-sc33 Praktikum-Angebot-2024/2025;Aktiv;Lernende;DiViS;bae84c47-0f77-4396-a027-63fd868ab3b5;;000000029927;01.08.2023;31.07.2025;28.01.2026
Franke;;Lia;;23.08.2006;Keine Angabe;;bs17;bs17;;;;;;mwp41;bs17-mwp41-Klasse-2024/2025;;;;;Aktiv;Lernende;DiViS;78837bc4-6c94-4ccb-be7e-262ea7c9bfd9;;000000083124;01.08.2024;31.07.2026;28.01.2027
Pohl;;Elias;;11.09.1999;Keine Angabe;;bs17;bs17;;;;;;web43;bs17-web43-Klasse-2024/2025;;;;bs17-web43 LF#04.1674 2.Hj-Angebot-2025/2026,bs17-web43 LF#03.1674 2.Hj-Angebot-2025/2026,bs17-web43 SuK 2.Hj-Angebot-2025/2026,bs17-web43 LF#06.1674 2.Hj-Angebot-2025/2026,bs17-web43 WuG 2.Hj-Angebot-2025/2026,bs17-web43 - LF 07 - Fachenglisch - 2. HJ-Angebot-2025/2026,bs17-web43 LF#05.1674 2.Hj-Angebot-2025/2026;Aktiv;Lernende;DiViS;bec49587-03a9-4796-8633-002c545d553f;;000000074007;01.08.2024;31.07.2026;28.01.2027
Rosenthal;;Finn;;08.11.2001;Keine Angabe;;bs17;bs17;;;;;;mk42;bs17-mk42-Klasse-2024/2025;;;;bs17-mk42 LF#03 Beschaffung-Angebot-2025/2026,bs17-mk42 LF#06 Marketingprojekt-Angebot-2025/2026,bs17-mk4 SuK Ha 1.+2.Hj-Angebot-2025/2026,bs17-mk42 LF#01 Ausbildungsbetrieb-Angebot-2025/2026,bs17-mk42 LF#04 Märkte analysieren-Angebot-2025/2026,bs17-mk42 LF#02 Rewe-Angebot-2025/2026,bs17-MK4 1.+2. Hj Video-Angebot-2025/2026,bs17-mk42 LF#07 K-Instrumente I-Angebot-2025/2026;Aktiv;Lernende;DiViS;9ce82599-4663-4549-921c-77fd97c285c6;;000000046344;01.08.2024;31.07.2026;28.01.2027
Arnold;;Maja;;05.04.2005;Keine Angabe;;bs17;bs17;;;;;;;;;;;;;maja.arnold@bs17.example.org;maja.arnold@bs17.example.org;Inaktiv;Lernende;DiViS;bbe9923e-1a17-41d7-931c-7c26dafb91aa;;000000033952;01.02.2025;30.04.2025;28.10.2025
Engel;;Rosa Linda;;15.11.2006;Keine Angabe;;bs17;bs17;;;;;;web50;bs17-web50-Klasse-2025/2026;;;;;;rosa.engel@bs17.example.org;rosa.engel@bs17.example.org;Inaktiv;Lernende;DiViS;eafbb1d7-5ccf-440c-a202-ab474054f531;;000000046731;01.08.2025;31.07.2027;28.01.2028
Graf;;Noah;;27.09.2003;Keine Angabe;;bs17;bs17;;;;;;kas50;bs17-kas50-Klasse-2025/2026;;;;;;noah.graf@bs17.example.org;noah.graf@bs17.example.org;Inaktiv;Lernende;DiViS;5564db48-3831-4c02-9583-ee80e66c1949;;000000099661;01.08.2025;31.07.2027;28.01.2028
Lorenz;;Mila;;19.05.2006;Keine Angabe;;bs17;bs17;;;;;;meg50;bs17-meg50-Klasse-2025/2026;;;;;;mila.lorenz@bs17.example.org;mila.lorenz@bs17.example.org;Inaktiv;Lernende;DiViS;cdea69f8-4811-45d0-9ec4-5e0db35b9046;;000000093160;01.08.2025;31.07.2028;28.01.2029
Wendler-Admin;;Markus;;01.01.1900;Keine Angabe;;bs17;bs17;;;;;;;;;;;;Aktiv;Schuladmin;Manuell;3efdfc8b-786a-43e6-8f95-3498f3f4abe8;;000000044460;05.02.2025;31.12.2099;30.06.2100
Neu-Ulmer Karl Otto Fritz;;+;;20.03.2000;Keine Angabe;;bs17;bs17;;;;;;va42;bs17-va42-Klasse-2024/2025;;;;;Aktiv;Lernende;DiViS;8895ac2d-9d3c-4d5b-a162-2146ddae4889;;000000040280;01.08.2024;31.07.2025;28.01.2026
Lefèvre;;Marie;;22.12.2005;Keine Angabe;;bs17;bs17;;;;;;mk42;bs17-mk42-Klasse-2024/2025;;;;bs17-mk42 LF#03 Beschaffung-Angebot-2025/2026,bs17-mk42 LF#06 Marketingprojekt-Angebot-2025/2026,bs17-mk4 SuK Sl 1.+2.Hj-Angebot-2025/2026,bs17-MK4 Ag Foto_KI 1.+2. Hj.-Angebot-2025/2026,bs17-mk42 LF#01 Ausbildungsbetrieb-Angebot-2025/2026,bs17-mk42 LF#04 Märkte analysieren-Angebot-2025/2026,bs17-mk42 LF#02 Rewe-Angebot-2025/2026,bs17-mk42 LF#07 K-Instrumente I-Angebot-2025/2026;Aktiv;Lernende;DiViS;af12e63d-fab0-4d16-89fe-a7fb610a6a70;;000000035176;01.08.2024;31.07.2026;28.01.2027
Jörns;;Tilda;;23.11.2007;Keine Angabe;;bs17;bs17;;;;;;kd31;bs17-kd31-Klasse-2024/2025;;;;;Aktiv;Lernende;DiViS;ca3febb0-d07e-4aed-bbc1-ffb172bc0631;;000000024838;01.08.2020;31.07.2026;28.01.2027
Strauß;;Konrad;;16.10.2003;Keine Angabe;;bs17;bs17;;;;;;meg32;bs17-meg32-Klasse-2024/2025;;;;;Aktiv;Lernende;DiViS;5ae460cf-ecb0-4010-a439-523b7f91e76f;;000000057404;01.08.2023;31.01.2026;31.07.2026
Dorée;;Ella Marie;;03.04.1998;Keine Angabe;;bs17;bs17;;;;;;mk41;bs17-mk41-Klasse-2024/2025;;;;;Aktiv;Lernende;DiViS;ece315f0-4e48-4c52-a771-cafe376c1b8e;;000000056527;01.08.2021;31.07.2027;28.01.2028
Van Der Berghe;;Noèl;;16.09.2004;Keine Angabe;;bs17;bs17;;;;;;mk34;bs17-mk34-Klasse-2024/2025;;;;bs17-mk34 FachE 2.Hj-Angebot-2025/2026,bs17-mk34 LF#09.0995 2.Hj-Angebot-2025/2026,bs17-mk34 LF#08.0995 2.Hj-Angebot-2025/2026,bs17-mk34 LF#11.0995 2.Hj-Angebot-2025/2026,bs17-mk34 WuG 2.Hj-Angebot-2025/2026,bs17-mk34 LF#05.0995 2.Hj-Angebot-2025/2026,bs17-mk34 LF#07.0995 2.Hj-Angebot-2025/2026;Aktiv;Lernende;DiViS;0a326ff5-6e6c-47ec-aef3-a4ec8beae95b;;000000087423;01.08.2023;31.01.2026;31.07.2026
Brandt;;Silke Marion;;14.06.1962;Keine Angabe;Br;bs17;bs17;;;;;;;;;;;;Aktiv;Lehrkraft;DiViS;353aaf9a-4966-4225-8172-22fcf942cacb;000000018383;01.05.2011;31.12.2099;30.06.2100
CSV
);
        $node = Tinebase_FileSystem::getInstance()->stat($path . '/import.csv');

        $oldValue = Tinebase_Config::getInstance()->{Tinebase_Config::ACCOUNT_TWIG_LOGIN};
        $raii = $this->_addCleanup(function () use ($oldValue) {
            $oldValue ? Tinebase_Config::getInstance()->{Tinebase_Config::ACCOUNT_TWIG_LOGIN} = $oldValue :
                Tinebase_Config::getInstance()->delete(Tinebase_Config::ACCOUNT_TWIG_LOGIN);
            Setup_Controller::getInstance()->clearCacheDir();
        });
        Tinebase_Config::getInstance()->{Tinebase_Config::ACCOUNT_TWIG_LOGIN} = '{{ account.accountFirstName|transliterate|removeSpace|trim[0:1]|lower }}{{ account.accountLastName|transliterate|removeSpace|lower }}';
        Setup_Controller::getInstance()->clearCacheDir();

        $importer = new Courses_Import_DivisCourses([
            'divisFile' => '/shared/unittest/import.csv',
            'teacherPwdFile' => '/shared/unittest/teacherPwdExport.docx',
        ]);
        $importer->import();

        $updatedNode = Tinebase_FileSystem::getInstance()->get($node->getId());
        $this->assertSame($node->revision, $updatedNode->revision);

        $notes = Tinebase_Notes::getInstance()->getNotesOfRecord(Tinebase_Model_Tree_Node::class, $node->getId());
        $this->assertSame(2, $notes->count());
        $note = $notes->find(fn(Tinebase_Model_Note $note) => strpos($note->note, 'last imported revision: ' . $node->revision) === 0, null);
        $this->assertNotNull($note, print_r($notes->toArray(), true));
        $this->assertStringContainsString(
            'import succeeded' . PHP_EOL .
            'created course: bos32' . PHP_EOL .
            'created course: av31' . PHP_EOL .
            'created course: avm31' . PHP_EOL .
            'created course: avm33' . PHP_EOL .
            'created course: mk44' . PHP_EOL .
            'created course: mk35' . PHP_EOL .
            'created course: sc31' . PHP_EOL .
            'created course: mf31' . PHP_EOL .
            'created course: mk41' . PHP_EOL, $note->note);
        $this->assertStringContainsString(
            'create teacher account: ', $note->note);
        foreach (['m.wendler', 's.brandt'] as $teacher) {
            $this->assertStringContainsString(
                $teacher . PHP_EOL, $note->note);
        }
        $this->assertStringContainsString(
            'create student account: bos32-m.kessler' . PHP_EOL .
            'create student account: av31-n.albers' . PHP_EOL .
            'create student account: avm31-l.hagen' . PHP_EOL .
            'create student account: avm33-j.petersen' . PHP_EOL .
            'create student account: mk44-c.ruland' . PHP_EOL .
            'create student account: avm33-f.sommer' . PHP_EOL .
            'create student account: av31-i.lindner' . PHP_EOL .
            'create student account: mk35-h.dietz' . PHP_EOL .
            'create student account: sc31-e.vogt' . PHP_EOL .
            'create student account: mf31-g.moeller' . PHP_EOL .
            'create student account: sc31-o.roth' . PHP_EOL .
            'create student account: mk41-j.kraus' . PHP_EOL .
            'create student account: meg34-a.seidel' . PHP_EOL .
            'create student account: sc33-m.busch' . PHP_EOL .
            'create student account: mwp41-l.franke' . PHP_EOL .
            'create student account: web43-e.pohl' . PHP_EOL .
            'create student account: mk42-f.rosenthal' . PHP_EOL .
            'create student account: va42-n.neu-ulmerkarlottofritz' . PHP_EOL .
            'create student account: mk42-m.lefevre' . PHP_EOL .
            'create student account: kd31-t.joerns' . PHP_EOL .
            'create student account: meg32-k.strauss' . PHP_EOL .
            'create student account: mk41-e.doree' . PHP_EOL .
            'create student account: mk34-n.vanderberghe', $note->note);

        $teacherPwdNod = Tinebase_FileSystem::getInstance()->stat($path . '/teacherPwdExport.docx');
        $teacherPwdExport = $this->getPlainTextFromDocx(Tinebase_FileSystem::getInstance()->getRealPathForHash($teacherPwdNod->hash));
        $this->assertStringContainsString('s.brandt', $teacherPwdExport);
        try {
            $sz = Tinebase_User::getInstance()->getUserByLoginName('s.brandt', Tinebase_Model_FullUser::class);
            $this->assertStringContainsString($sz->xprops()['autoGenPwd'], $teacherPwdExport);
        } catch (Tinebase_Exception_NotFound $tenf) {
            // TODO make this work if teacher loginname also has "class" prefix
        }
        $this->assertStringContainsString('m.wendler', $teacherPwdExport);

        $bos32 = Courses_Controller_Course::getInstance()->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Courses_Model_Course::class, [
                ['field' => 'name', 'operator' => 'equals', 'value' => 'bos32'],
            ]))->getFirstRecord();
        $this->assertNotNull($bos32);
        $attachments = Tinebase_FileSystem_RecordAttachments::getInstance()->getRecordAttachments($bos32);
        $this->assertSame(1, $attachments->count());
        $studentPwdExport = $this->getPlainTextFromDocx(Tinebase_FileSystem::getInstance()->getRealPathForHash($attachments->getFirstRecord()->hash));
        $this->assertSame(1, preg_match('/Mara LouKesslerBenutzer: bos32-m.kesslerPasswort: (.*)E-Mail:bos32-m.kessler/', $studentPwdExport, $m), $studentPwdExport);
        $studentPwd = $m[1];

        $student = Tinebase_User::getInstance()->getUserByLoginName('bos32-m.kessler');
        file_put_contents('tine20://' . $path . '/import.csv',
            <<<CSV
Nachname;Nachname Kurzform;Vorname;Rufname;Geburtsdatum;Geschlecht;Kürzel;Schulen;Stammschule;Schulform;Jahrgangsstufe;Benutzerkennung;Weitere E-Mail-Adressen;E-Mail-Aliasse;Klassen (aktiv);Klassen (aktiv) interner Gruppenname;Klassen (alle);Klassen (alle) interner Gruppenname;Angebote;Manuelle Gruppen;Status;Rolle;Quelle;Interne ID;Export ID;Kurze ID;Gültig ab;Gültig bis;Löschdatum
Kesler;;Mara Lou;;12.04.2007;Keine Angabe;;bs17;bs17;;;;;;bos32;bs17-bos32-Klasse-2024/2025;;;;;Aktiv;Lernende;DiViS;7ea64373-087d-4e0a-a742-6a188aaeb126;;000000042567;01.08.2024;31.07.2025;28.01.2026
CSV
        );

        $node = Tinebase_FileSystem::getInstance()->stat($path . '/import.csv');
        $this->assertSame((int)$updatedNode->revision + 1, (int)$node->revision);

        $importer = new Courses_Import_DivisCourses([
            'divisFile' => '/shared/unittest/import.csv',
            'teacherPwdFile' => '/shared/unittest/teacherPwdExport.docx',
        ]);
        $importer->import();

        $updatedNode = Tinebase_FileSystem::getInstance()->get($node->getId());
        $this->assertSame($node->revision, $updatedNode->revision);

        $notes = Tinebase_Notes::getInstance()->getNotesOfRecord(Tinebase_Model_Tree_Node::class, $node->getId());
        $this->assertSame(3, $notes->count());
        $note = $notes->find(fn(Tinebase_Model_Note $note) => strpos($note->note, 'old: last imported revision: ' . ($node->revision - 1)) === 0, null);
        $this->assertNotNull($note, print_r($notes->toArray(), true));
        /** @var Tinebase_Model_Note $note */
        $note = $notes->find(fn(Tinebase_Model_Note $note) => strpos($note->note, 'last imported revision: ' . $node->revision) === 0, null);
        $this->assertNotNull($note, print_r($notes->toArray(), true));

        $this->assertStringContainsString(
            'import succeeded' . PHP_EOL .
            'no new courses to create' . PHP_EOL .
            'rename student Mara Lou Kessler to Mara Lou Kesler' . PHP_EOL .
            'expiring student ', $note->note);
        $updatedStudent = Tinebase_User::getInstance()->getUserByLoginName('bos32-m.kesler');
        $this->assertSame($student->getId(), $updatedStudent->getId());

        $attachments = Tinebase_FileSystem_RecordAttachments::getInstance()->getRecordAttachments($bos32);
        $this->assertSame(2, $attachments->count());
        $attachment = $attachments->filter(function(Tinebase_Model_Tree_Node $node) {
            return strpos($node->name, '(') !== false;
        })->getFirstRecord();
        $this->assertNotNull($attachment);
        $studentPwdExport = $this->getPlainTextFromDocx(Tinebase_FileSystem::getInstance()->getRealPathForHash($attachment->hash));
        $this->assertSame(1, preg_match('/Mara LouKeslerBenutzer: bos32-m.keslerPasswort: (.*)E-Mail:bos32-m.kesler/', $studentPwdExport, $m));
        $this->assertSame($studentPwd, $m[1]);

        file_put_contents('tine20://' . $path . '/import.csv',
            <<<CSV
Nachname;Nachname Kurzform;Vorname;Rufname;Geburtsdatum;Geschlecht;Kürzel;Schulen;Stammschule;Schulform;Jahrgangsstufe;Benutzerkennung;Weitere E-Mail-Adressen;E-Mail-Aliasse;Klassen (aktiv);Klassen (aktiv) interner Gruppenname;Klassen (alle);Klassen (alle) interner Gruppenname;Angebote;Manuelle Gruppen;Status;Rolle;Quelle;Interne ID;Export ID;Kurze ID;Gültig ab;Gültig bis;Löschdatum
Kesler;;Mara Lou;;12.04.2007;Keine Angabe;;bs17;bs17;;;;;;av31;bs17-av31-Klasse-2024/2025;;;;;Aktiv;Lernende;DiViS;7ea64373-087d-4e0a-a742-6a188aaeb126;;000000042567;01.08.2024;31.07.2025;28.01.2026
CSV
        );

        $node = Tinebase_FileSystem::getInstance()->stat($path . '/import.csv');
        $this->assertSame((int)$updatedNode->revision + 1, (int)$node->revision);

        $importer = new Courses_Import_DivisCourses([
            'divisFile' => '/shared/unittest/import.csv',
            'teacherPwdFile' => '/shared/unittest/teacherPwdExport.docx',
        ]);
        $importer->import();

        $updatedNode = Tinebase_FileSystem::getInstance()->get($node->getId());
        $this->assertSame($node->revision, $updatedNode->revision);

        $notes = Tinebase_Notes::getInstance()->getNotesOfRecord(Tinebase_Model_Tree_Node::class, $node->getId());
        $this->assertSame(4, $notes->count());
        /** @var Tinebase_Model_Note $note */
        $note = $notes->find(fn(Tinebase_Model_Note $note) => strpos($note->note, 'last imported revision: ' . $node->revision) === 0, null);
        $this->assertNotNull($note, print_r($notes->toArray(), true));
        $this->assertStringContainsString(
            'import succeeded' . PHP_EOL .
            'no new courses to create' . PHP_EOL .
            'remove student: bos32-m.kesler from course: bos32' . PHP_EOL .
            'add student: bos32-m.kesler to course: av31', $note->note);

        $student = Tinebase_User::getInstance()->getUserByLoginName('av31-m.kesler');
        self::assertEquals('av31-m.kesler@mail.test', $student->accountEmailAddress);
        $mailAccount = Admin_Controller_EmailAccount::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Felamimail_Model_Account::class, [
                ['field' => 'user_id', 'operator' => 'equals', 'value' => $student->getId()],
            ]))->getFirstRecord();
        self::assertNotNull($mailAccount);
        self::assertEquals('av31-m.kesler@mail.test', $mailAccount->name);

        $raii();
    }
}
