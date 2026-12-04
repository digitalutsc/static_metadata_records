<?php

namespace Drupal\Tests\static_metadata_records\Kernel;

use Drupal\static_metadata_records\Plugin\MetadataExtractor\DCExtractor;
use Drupal\static_metadata_records\Plugin\MetadataExtractor\MODSExtractor;
use Drupal\KernelTests\KernelTestBase;

/**
 * Test to verify the parsed body content.
 *
 * @group static_metadata_records
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
class ResponseValidationTest extends KernelTestBase {
  /**
   * A valid OAI-PMH GetRecord response with a DC record.
   */
  const DC_RESPONSE = '<?xml version="1.0"?>
<OAI-PMH xmlns="http://www.openarchives.org/OAI/2.0/"><GetRecord><record><header><identifier>oai:islandora.dev:node-1</identifier></header><metadata><oai_dc:dc xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:oai_dc="http://www.openarchives.org/OAI/2.0/oai_dc/"><dc:title>Test</dc:title></oai_dc:dc></metadata></record></GetRecord></OAI-PMH>';

  /**
   * The DC record parseBody() extracts from DC_RESPONSE.
   */
  const DC_RECORD = '<oai_dc:dc xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:oai_dc="http://www.openarchives.org/OAI/2.0/oai_dc/">
  <dc:title>Test</dc:title>
</oai_dc:dc>';

  /**
   * A valid OAI-PMH GetRecord response with a MODS record.
   */
  const MODS_RESPONSE = '<?xml version="1.0"?>
<OAI-PMH xmlns="http://www.openarchives.org/OAI/2.0/"><GetRecord><record><header><identifier>oai:islandora.dev:node-1</identifier></header><metadata><mods xmlns="http://www.loc.gov/mods/v3"><titleInfo><title>Test</title></titleInfo></mods></metadata></record></GetRecord></OAI-PMH>';

  /**
   * The MODS record parseBody() extracts from MODS_RESPONSE.
   */
  const MODS_RECORD = '<mods xmlns="http://www.loc.gov/mods/v3">
  <titleInfo>
    <title>Test</title>
  </titleInfo>
</mods>';

  /**
   * A response that claims to be OAI-PMH but is not well-formed XML.
   */
  const BROKEN_RESPONSE = '<?xml version="1.0"?><OAI-PMH><GetRecord><metadata></GetRecord>';

  /**
   * Modules to enable.
   *
   * @var array
   */
  protected static $modules = [
    'system',
    'user',
    'static_metadata_records',
  ];

  /**
   * The setup function.
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system', 'static_metadata_records']);
  }

  /**
   * VALID TESTS.
   */
  public function testDcResponseValidation() {
    $extractor = new DCExtractor();
    $body_to_parse = '<?xml version="1.0"?>
<OAI-PMH xmlns="http://www.openarchives.org/OAI/2.0/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="http://www.openarchives.org/OAI/2.0/ http://www.openarchives.org/OAI/2.0/OAI-PMH.xsd"><responseDate>2026-02-17T14:47:46Z</responseDate><request verb="GetRecord" metadataPrefix="oai_dc">https://islandora.dev/oai/request</request><GetRecord><record><header><identifier>oai:islandora.dev:node-101</identifier><datestamp>2026-02-17T14:08:59Z</datestamp><setSpec>oai_pmh_default_set:entity_reference_1</setSpec></header><metadata><oai_dc:dc xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:oai_dc="http://www.openarchives.org/OAI/2.0/oai_dc/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="http://www.openarchives.org/OAI/2.0/oai_dc/ http://www.openarchives.org/OAI/2.0/oai_dc.xsd"><dc:title>Custom Module Testing Page</dc:title>
                  <dc:description>This is a page created for testing the development of my Drupal Custom Module named &quot;Static Metadata Records&quot;.</dc:description>
                  <dc:date>1981-03</dc:date>
                  <dc:format>1 item</dc:format></oai_dc:dc></metadata></record></GetRecord></OAI-PMH>
';
    $expected = '<oai_dc:dc xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:oai_dc="http://www.openarchives.org/OAI/2.0/oai_dc/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="http://www.openarchives.org/OAI/2.0/oai_dc/ http://www.openarchives.org/OAI/2.0/oai_dc.xsd">
  <dc:title>Custom Module Testing Page</dc:title>
  <dc:description>This is a page created for testing the development of my Drupal Custom Module named "Static Metadata Records".</dc:description>
  <dc:date>1981-03</dc:date>
  <dc:format>1 item</dc:format>
</oai_dc:dc>';
    $actual = $extractor->parseBody($body_to_parse);
    $this->assertEquals($expected, $actual);
  }

  /**
   * VALID TESTS.
   */
  public function testModsResponseValidation() {
    $extractor = new MODSExtractor();
    $body_to_parse = '<?xml version="1.0"?>
<OAI-PMH xmlns="http://www.openarchives.org/OAI/2.0/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="http://www.openarchives.org/OAI/2.0/ http://www.openarchives.org/OAI/2.0/OAI-PMH.xsd"><responseDate>2026-02-17T14:47:45Z</responseDate><request verb="GetRecord" metadataPrefix="mods">https://islandora.dev/oai/request</request><GetRecord><record><header><identifier>oai:islandora.dev:node-101</identifier><datestamp>2026-02-17T14:08:59Z</datestamp><setSpec>oai_pmh_default_set:entity_reference_1</setSpec></header><metadata><mods xmlns="http://www.loc.gov/mods/v3" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="http://www.loc.gov/mods/v3 http://www.loc.gov/standards/mods/v3/mods-3-7.xsd"><titleInfo>
  <title lang="eng">Custom Module Testing Page</title>
  </titleInfo>



<name type="">
    <role>
      <roleTerm type="text"></roleTerm>
    </role>
    <namePart></namePart>
</name>

<typeOfResource></typeOfResource>
<genre> </genre>
<abstract>This is a page created for testing the development of my Drupal Custom Module named &amp;quot;Static Metadata Records&amp;quot;.</abstract>
<language>
      <languageTerm authority="iso639-2b" type="code"></languageTerm>
  </language>
<originInfo>
  <publisher></publisher>
  <place>
    <placeTerm type="text"></placeTerm>
    <placeTerm authority="marccountry"></placeTerm>
  </place>
  <dateCreated keyDate="yes"></dateCreated>
      <copyrightDate></copyrightDate>
</originInfo>
<physicalDescription>
  <form authority="smd"></form>
  <extent>1 item</extent>
  <reformattingQuality></reformattingQuality>
  <digitalOrigin>reformatted digital</digitalOrigin>
  <internetMediaType></internetMediaType>
  <note></note>
</physicalDescription>
<subject authority="local">
      <topic></topic>
        <geographic></geographic>
        <temporal></temporal>
   
    
    
  <name type="">
    <namePart></namePart>
  </name>
  
  <hierarchicalGeographic>
    <continent></continent>
    <country></country>
    <state></state>
    <province></province>
    <region></region>
    <county></county>
    <island></island>
    <city></city>
    <citySection></citySection>
  </hierarchicalGeographic>
  <cartographics>
    <coordinates></coordinates>
  </cartographics>
</subject>
<accessCondition type="use and reproduction"></accessCondition>
<location>
  <url usage="primary display"></url>
  </location>
<identifier type="uri"></identifier>
<identifier type="local"></identifier>
<identifier type="ark"></identifier>
<note></note>
<recordInfo>
        <languageOfCataloging>
          <languageTerm authority="iso639-2b" type="code">eng</languageTerm>
    </languageOfCataloging>
</recordInfo></mods></metadata></record></GetRecord></OAI-PMH>
';
    $expected = '<mods xmlns="http://www.loc.gov/mods/v3" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="http://www.loc.gov/mods/v3 http://www.loc.gov/standards/mods/v3/mods-3-7.xsd">
  <titleInfo>
    <title lang="eng">Custom Module Testing Page</title>
  </titleInfo>
  <name type="">
    <role>
      <roleTerm type="text"/>
    </role>
    <namePart/>
  </name>
  <typeOfResource/>
  <genre> </genre>
  <abstract>This is a page created for testing the development of my Drupal Custom Module named &amp;quot;Static Metadata Records&amp;quot;.</abstract>
  <language>
    <languageTerm authority="iso639-2b" type="code"/>
  </language>
  <originInfo>
    <publisher/>
    <place>
      <placeTerm type="text"/>
      <placeTerm authority="marccountry"/>
    </place>
    <dateCreated keyDate="yes"/>
    <copyrightDate/>
  </originInfo>
  <physicalDescription>
    <form authority="smd"/>
    <extent>1 item</extent>
    <reformattingQuality/>
    <digitalOrigin>reformatted digital</digitalOrigin>
    <internetMediaType/>
    <note/>
  </physicalDescription>
  <subject authority="local">
    <topic/>
    <geographic/>
    <temporal/>
    <name type="">
      <namePart/>
    </name>
    <hierarchicalGeographic>
      <continent/>
      <country/>
      <state/>
      <province/>
      <region/>
      <county/>
      <island/>
      <city/>
      <citySection/>
    </hierarchicalGeographic>
    <cartographics>
      <coordinates/>
    </cartographics>
  </subject>
  <accessCondition type="use and reproduction"/>
  <location>
    <url usage="primary display"/>
  </location>
  <identifier type="uri"/>
  <identifier type="local"/>
  <identifier type="ark"/>
  <note/>
  <recordInfo>
    <languageOfCataloging>
      <languageTerm authority="iso639-2b" type="code">eng</languageTerm>
    </languageOfCataloging>
  </recordInfo>
</mods>';
    $actual = $extractor->parseBody($body_to_parse);

    $this->assertEquals($expected, $actual);
  }

  /**
   * EMPTY BODY.
   */
  public function testDcParseBodyEmpty() {
    $extractor = new DCExtractor();
    $body_to_parse = "";
    $actual = $extractor->parseBody($body_to_parse);
    $this->assertNull($actual);
  }

  /**
   * EMPTY BODY.
   */
  public function testModsParseBodyEmpty() {
    $extractor = new MODSExtractor();
    $body_to_parse = "";
    $actual = $extractor->parseBody($body_to_parse);
    $this->assertNull($actual);
  }

  /**
   * INVALID XML.
   */
  public function testDcInvalidXml() {
    $extractor = new DCExtractor();
    $body_to_parse = '<?xml version="1.0"?><OAI-PMH><incomplete>';
    $actual = $extractor->parseBody($body_to_parse);
    $this->assertNull($actual);
  }

  /**
   * INVALID XML.
   */
  public function testModsInvalidXml() {
    $extractor = new MODSExtractor();
    $body_to_parse = '<?xml version="1.0"?><OAI-PMH><incomplete>';
    $actual = $extractor->parseBody($body_to_parse);
    $this->assertNull($actual);
  }

  /**
   * NO XML TAG.
   */
  public function testDcNoXmlTag() {
    $extractor = new DCExtractor();
    $body_to_parse = '<OAI-PMH xmlns="http://www.openarchives.org/OAI/2.0/"><responseDate>2026-01-30T18:17:14Z</responseDate><request verb="GetRecord" metadataPrefix="oai_dc">https://islandora.dev/oai/request</request><GetRecord><record><header><identifier>oai:islandora.dev:node-101</identifier></header><metadata><oai_dc:dc xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>Test</dc:title></oai_dc:dc></metadata></record></GetRecord></OAI-PMH>';
    $actual = $extractor->parseBody($body_to_parse);
    $this->assertNull($actual);
  }

  /**
   * NO XML TAG.
   */
  public function testModsNoXmlTag() {
    $extractor = new MODSExtractor();
    $body_to_parse = '<OAI-PMH xmlns="http://www.openarchives.org/OAI/2.0/"><responseDate>2026-01-30T18:23:56Z</responseDate><request verb="GetRecord" metadataPrefix="mods">https://islandora.dev/oai/request</request><GetRecord><record><header><identifier>oai:islandora.dev:node-101</identifier></header><metadata><mods xmlns="http://www.loc.gov/mods/v3"><titleInfo><title>Test</title></titleInfo></mods></metadata></record></GetRecord></OAI-PMH>';
    $actual = $extractor->parseBody($body_to_parse);
    $this->assertNull($actual);
  }

  /**
   * NO OAI-PMG TAG.
   */
  public function testDcNoOaiPmhTag() {
    $extractor = new DCExtractor();
    $body_to_parse = '<?xml version="1.0"?><some><xml><metadata><oai_dc:dc xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>Test</dc:title></oai_dc:dc></metadata></xml></some>';
    $actual = $extractor->parseBody($body_to_parse);
    $this->assertNull($actual);
  }

  /**
   * NO OAI-PMG TAG.
   */
  public function testModsNoOaiPmhTag() {
    $extractor = new MODSExtractor();
    $body_to_parse = '<?xml version="1.0"?><some><xml><metadata><mods xmlns="http://www.loc.gov/mods/v3"><titleInfo><title>Test</title></titleInfo></mods></metadata></xml></some>';
    $actual = $extractor->parseBody($body_to_parse);
    $this->assertNull($actual);
  }

  /**
   * NO METADATA TAG.
   */
  public function testDcNoMetadataTags() {
    $extractor = new DCExtractor();
    $body_to_parse = '<?xml version="1.0"?><OAI-PMH xmlns="http://www.openarchives.org/OAI/2.0/"><responseDate>2026-01-30T18:17:14Z</responseDate><request verb="GetRecord" metadataPrefix="oai_dc">https://islandora.dev/oai/request</request><GetRecord><record><header><identifier>oai:islandora.dev:node-101</identifier></header></record></GetRecord></OAI-PMH>';
    $actual = $extractor->parseBody($body_to_parse);
    $this->assertNull($actual);
  }

  /**
   * NO METADATA TAG.
   */
  public function testModsNoMetadataTags() {
    $extractor = new MODSExtractor();
    $body_to_parse = '<?xml version="1.0"?><OAI-PMH xmlns="http://www.openarchives.org/OAI/2.0/"><responseDate>2026-01-30T18:23:56Z</responseDate><request verb="GetRecord" metadataPrefix="mods">https://islandora.dev/oai/request</request><GetRecord><record><header><identifier>oai:islandora.dev:node-101</identifier></header></record></GetRecord></OAI-PMH>';
    $actual = $extractor->parseBody($body_to_parse);
    $this->assertNull($actual);
  }

  /**
   * EMPTY METADATA TAGS.
   */
  public function testDcEmptyMetadata() {
    $extractor = new DCExtractor();
    $body_to_parse = '<?xml version="1.0"?><OAI-PMH xmlns="http://www.openarchives.org/OAI/2.0/"><responseDate>2026-01-30T18:17:14Z</responseDate><request verb="GetRecord" metadataPrefix="oai_dc">https://islandora.dev/oai/request</request><GetRecord><record><header><identifier>oai:islandora.dev:node-101</identifier></header><metadata></metadata></record></GetRecord></OAI-PMH>';
    $actual = $extractor->parseBody($body_to_parse);
    $this->assertEquals('', $actual);
  }

  /**
   * EMPTY METADATA TAGS.
   */
  public function testModsEmptyMetadata() {
    $extractor = new MODSExtractor();
    $body_to_parse = '<?xml version="1.0"?><OAI-PMH xmlns="http://www.openarchives.org/OAI/2.0/"><responseDate>2026-01-30T18:23:56Z</responseDate><request verb="GetRecord" metadataPrefix="mods">https://islandora.dev/oai/request</request><GetRecord><record><header><identifier>oai:islandora.dev:node-101</identifier></header><metadata></metadata></record></GetRecord></OAI-PMH>';
    $actual = $extractor->parseBody($body_to_parse);
    $this->assertEquals('', $actual);
  }

  /**
   * OAI-PMH ERROR RESPONSE.
   */
  public function testOaiErrorResponse() {
    $body = '<?xml version="1.0"?>
<OAI-PMH xmlns="http://www.openarchives.org/OAI/2.0/"><responseDate>2026-01-30T18:17:14Z</responseDate><request verb="GetRecord">https://islandora.dev/oai/request</request><error code="idDoesNotExist">No matching identifier</error></OAI-PMH>';
    $this->assertNull((new DCExtractor())->parseBody($body));
    $this->assertNull((new MODSExtractor())->parseBody($body));
  }

  /**
   * A BROKEN RESPONSE DOES NOT REJECT THE NEXT ONE.
   *
   * The queue worker parses the responses for many nodes in one process.
   */
  public function testDcAfterBrokenResponse() {
    $extractor = new DCExtractor();
    $this->assertNull($extractor->parseBody(self::BROKEN_RESPONSE));
    $this->assertSame(self::DC_RECORD, $extractor->parseBody(self::DC_RESPONSE));
    $this->assertSame(self::DC_RECORD, $extractor->parseBody(self::DC_RESPONSE));
  }

  /**
   * A BROKEN RESPONSE DOES NOT REJECT THE NEXT ONE.
   */
  public function testModsAfterBrokenResponse() {
    $extractor = new MODSExtractor();
    $this->assertNull($extractor->parseBody(self::BROKEN_RESPONSE));
    $this->assertSame(self::MODS_RECORD, $extractor->parseBody(self::MODS_RESPONSE));
  }

  /**
   * A BROKEN DC RESPONSE DOES NOT REJECT THE MODS RESPONSE OF THE SAME NODE.
   */
  public function testModsAfterBrokenDcResponse() {
    $this->assertNull((new DCExtractor())->parseBody(self::BROKEN_RESPONSE));
    $this->assertSame(self::MODS_RECORD, (new MODSExtractor())->parseBody(self::MODS_RESPONSE));
  }

}
