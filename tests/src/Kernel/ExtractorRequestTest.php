<?php

namespace Drupal\Tests\static_metadata_records\Kernel;

use Drupal\static_metadata_records\Plugin\MetadataExtractor\DCExtractor;
use Drupal\static_metadata_records\Plugin\MetadataExtractor\MODSExtractor;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the OAI-PMH requests of the DC and MODS extractors.
 *
 * The request goes to https on the current request's host; nothing listens
 * on 127.0.0.1:443 here, so it fails like an unreachable endpoint.
 *
 * @group static_metadata_records
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
class ExtractorRequestTest extends StaticMetadataRecordsKernelTestBase {

  /**
   * Request options as the queue worker sends them.
   *
   * @var array
   */
  protected $options = [
    'headers' => ['Authorization' => 'Bearer test'],
  ];

  /**
   * Makes the given URL the current request.
   *
   * @param string $url
   *   The URL.
   */
  protected function setCurrentRequest(string $url): void {
    $request = Request::create($url);
    $request->setSession($this->container->get('session'));
    $this->container->get('request_stack')->push($request);
  }

  /**
   * Tests that a failed DC request returns NULL and logs the reason.
   */
  public function testDcRequestFailure(): void {
    $this->setCurrentRequest('http://127.0.0.1/');
    $this->assertNull((new DCExtractor())->getData(5, $this->options));
    $this->assertLogged('Exception in DC Records for node 5.');
    // The log names the URL that failed (Guzzle's message includes it).
    $this->assertLogged('https://127.0.0.1/oai/request?identifier=oai%3A127.0.0.1%3Anode-5&metadataPrefix=oai_dc&verb=GetRecord');
  }

  /**
   * Tests that a failed MODS request returns NULL and logs the reason.
   */
  public function testModsRequestFailure(): void {
    $this->setCurrentRequest('http://127.0.0.1/');
    $this->assertNull((new MODSExtractor())->getData(7, $this->options));
    $this->assertLogged('Exception in MODS Records for node 7.');
    $this->assertLogged('https://127.0.0.1/oai/request?identifier=oai%3A127.0.0.1%3Anode-7&metadataPrefix=mods&verb=GetRecord');
  }

  /**
   * Tests that the port is left out of the OAI identifier.
   *
   * The rest_oai_pmh module builds identifiers from the host without the
   * port, so the extractors must too.
   */
  public function testPortLeftOutOfIdentifier(): void {
    $this->setCurrentRequest('http://127.0.0.1:8282/');
    $this->assertNull((new DCExtractor())->getData(9, $this->options));
    $this->assertLogged('identifier=oai%3A127.0.0.1%3Anode-9&');
  }

}
