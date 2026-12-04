<?php

namespace Drupal\Tests\static_metadata_records\Kernel;

use Drupal\node\Entity\Node;
use Drupal\static_metadata_records\Drush\Commands\MetadataRecordsCommands;

/**
 * Tests the metadata-records:metadataRecords Drush command.
 *
 * @group static_metadata_records
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
class DrushCommandTest extends StaticMetadataRecordsKernelTestBase {

  /**
   * Files written by the test, removed in tearDown().
   *
   * @var string[]
   */
  protected $files = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $types = [
      101 => 'islandora_object',
      102 => 'page',
      103 => 'islandora_object',
    ];
    foreach ($types as $nid => $type) {
      Node::create([
        'nid' => $nid,
        'type' => $type,
        'title' => "Node $nid",
      ])->save();
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    foreach ($this->files as $file) {
      @unlink($file);
    }
    parent::tearDown();
  }

  /**
   * Writes a file in the system temporary directory.
   *
   * @param string $contents
   *   The file contents.
   * @param string $extension
   *   The file extension.
   *
   * @return string
   *   The file's full path.
   */
  protected function writeFile(string $contents, string $extension = 'csv'): string {
    $path = sys_get_temp_dir() . '/smr_' . $this->randomMachineName() . '.' . $extension;
    file_put_contents($path, $contents);
    $this->files[] = $path;
    return $path;
  }

  /**
   * Runs the command.
   *
   * @param mixed $uid
   *   The --uid option.
   * @param string $file
   *   The --file option.
   */
  protected function runCommand($uid, string $file): void {
    (new MetadataRecordsCommands())->metadataRecords([
      'uid' => $uid,
      'file' => $file,
    ]);
  }

  /**
   * Tests a non-numeric --uid.
   */
  public function testNonNumericUid(): void {
    $this->runCommand('admin', $this->writeFile("101\n"));
    $this->assertSame([], $this->getQueuedData());
    $this->assertLogged('You must provide a numeric value for the uid.');
  }

  /**
   * Tests a missing --file.
   */
  public function testMissingFileOption(): void {
    $this->runCommand('1', '');
    $this->assertSame([], $this->getQueuedData());
    $this->assertLogged('You must provide a file path using the --file option.');
  }

  /**
   * Tests a file that does not exist.
   */
  public function testFileNotFound(): void {
    $path = sys_get_temp_dir() . '/smr_missing_' . $this->randomMachineName() . '.csv';
    $this->runCommand('1', $path);
    $this->assertSame([], $this->getQueuedData());
    $this->assertLogged("File not found: $path.");
  }

  /**
   * Tests a file that is not a CSV file.
   */
  public function testNonCsvFile(): void {
    $path = $this->writeFile("101\n", 'txt');
    $this->runCommand('1', $path);
    $this->assertSame([], $this->getQueuedData());
    $this->assertLogged("File must be a CSV file: $path.");
  }

  /**
   * Tests reading node IDs from a CSV file.
   *
   * A header row, blank lines, non-numeric values, missing nodes and
   * excluded nodes are skipped; only the first column is read.
   */
  public function testCsvRows(): void {
    // Basic pages are excluded (no field to filter on, so all of them).
    $this->config('static_metadata_records.settings')
      ->set('excluded_content_types', ['page'])
      ->save();
    $path = $this->writeFile("nid,title\r\n101,First\r\n\r\nabc\r\n999\r\n102\r\n103,\"Third, with a comma\"\r\n", 'CSV');

    $this->runCommand('7', $path);

    $queued = $this->getQueuedData();
    $this->assertCount(2, $queued);
    $this->assertEquals(101, $queued[0]->nid);
    $this->assertEquals(7, $queued[0]->uid);
    $this->assertEquals(103, $queued[1]->nid);
    $this->assertEquals(7, $queued[1]->uid);
    $this->assertLogged("Invalid node ID 'nid'. Node ID must be numeric.");
    $this->assertLogged("Invalid node ID 'abc'. Node ID must be numeric.");
    $this->assertLogged('Node 999 skipped.');
    $this->assertLogged('Node 102 skipped.');
    $this->assertLogged('Successfully added 2 nodes to the queue.');
  }

  /**
   * Tests that reading the CSV file raises no PHP deprecation.
   *
   * PHP 8.4 deprecates calling fgetcsv() without its $escape argument.
   */
  public function testCsvReadingRaisesNoDeprecation(): void {
    $path = $this->writeFile("101\n103\n");
    $deprecations = [];
    set_error_handler(function (int $errno, string $message) use (&$deprecations) {
      $deprecations[] = $message;
      return TRUE;
    }, E_DEPRECATED);
    try {
      $this->runCommand('1', $path);
    }
    finally {
      restore_error_handler();
    }
    $this->assertSame([], $deprecations, implode("\n", $deprecations));
    $this->assertCount(2, $this->getQueuedData());
  }

}
