<?php

namespace Drupal\Tests\static_metadata_records\Kernel;

use Drupal\key\Entity\Key;
use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;
use Drupal\static_metadata_records_test\EventSubscriber\JwtGenerateSubscriber;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the static_metadata_records_queue queue worker.
 *
 * The extractors request the site's own OAI-PMH endpoint over https on the
 * request's host. Tests point the request at 127.0.0.1, where nothing
 * listens on port 443, so every request fails the way an unreachable or
 * misconfigured endpoint does on a site.
 *
 * @group static_metadata_records
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
class QueueWorkerTest extends StaticMetadataRecordsKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'node',
    'field',
    'text',
    'filter',
    'dblog',
    'key',
    'jwt',
    'jwt_test',
    'static_metadata_records',
    'static_metadata_records_test',
  ];

  /**
   * The queue worker under test.
   *
   * @var \Drupal\Core\Queue\QueueWorkerInterface
   */
  protected $worker;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['key', 'jwt']);
    $this->addField('field_dc');
    $this->addField('field_mods');
    $this->createUserWithId(5);
    $this->createUserWithId(6, FALSE);

    $request = Request::create('http://127.0.0.1/');
    $request->setSession($this->container->get('session'));
    $this->container->get('request_stack')->push($request);

    $this->worker = $this->container->get('plugin.manager.queue_worker')
      ->createInstance(self::QUEUE);
  }

  /**
   * Configures the HMAC key that jwt_test ships as the JWT signing key.
   */
  protected function configureJwtKey(): void {
    $this->installConfig(['jwt_test']);
  }

  /**
   * Creates a repository item with existing record values.
   *
   * @return \Drupal\node\NodeInterface
   *   The saved node.
   */
  protected function createItem(): NodeInterface {
    $node = Node::create([
      'type' => 'islandora_object',
      'title' => 'Item',
      'field_dc' => 'old dc',
      'field_mods' => 'old mods',
    ]);
    $node->save();
    return $node;
  }

  /**
   * Builds a queue item as the hooks and the Drush command do.
   *
   * @param int|string $nid
   *   The node ID.
   * @param int|string $uid
   *   The user ID.
   *
   * @return object
   *   The queue item data.
   */
  protected function item($nid, $uid): object {
    $item = new \stdClass();
    $item->nid = $nid;
    $item->uid = $uid;
    return $item;
  }

  /**
   * Asserts the node's record fields still hold their original values.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node.
   */
  protected function assertRecordsUnchanged(NodeInterface $node): void {
    $this->container->get('entity_type.manager')->getStorage('node')
      ->resetCache([$node->id()]);
    $reloaded = Node::load($node->id());
    $this->assertSame('old dc', $reloaded->get('field_dc')->value);
    $this->assertSame('old mods', $reloaded->get('field_mods')->value);
  }

  /**
   * Tests the queue worker plugin definition.
   */
  public function testDefinition(): void {
    $definition = $this->container->get('plugin.manager.queue_worker')
      ->getDefinition(self::QUEUE);
    $this->assertSame(60, $definition['cron']['time']);
  }

  /**
   * Tests that an item for a deleted node is dropped quietly.
   */
  public function testMissingNode(): void {
    $this->worker->processItem($this->item(999, 5));
    $this->assertSame([], $this->getLogMessages());
    $this->assertSame([], $this->container->get('state')->get(JwtGenerateSubscriber::UIDS, []));
  }

  /**
   * Tests an item queued for a user that no longer exists.
   */
  public function testMissingUser(): void {
    $node = $this->createItem();
    $this->worker->processItem($this->item($node->id(), 99));
    $this->assertLogged('User not found with uid 99.');
    $this->assertRecordsUnchanged($node);
  }

  /**
   * Tests an item queued for a blocked user.
   */
  public function testBlockedUser(): void {
    $node = $this->createItem();
    $this->worker->processItem($this->item($node->id(), 6));
    $this->assertLogged('User is blocked with uid 6.');
    $this->assertSame([], $this->container->get('state')->get(JwtGenerateSubscriber::UIDS, []));
    $this->assertRecordsUnchanged($node);
  }

  /**
   * Tests processing when the JWT private key file is missing.
   */
  public function testJwtKeyFileMissing(): void {
    Key::create([
      'id' => 'missing_file',
      'label' => 'Missing file',
      'key_type' => 'jwt_rs',
      'key_type_settings' => ['algorithm' => 'RS256'],
      'key_provider' => 'file',
      'key_provider_settings' => [
        'file_location' => '/nonexistent/private.key',
        'base64_encoded' => FALSE,
        'strip_line_breaks' => FALSE,
      ],
      'key_input' => 'none',
    ])->save();
    $this->config('jwt.config')
      ->set('algorithm', 'RS256')
      ->set('key_id', 'missing_file')
      ->save();
    $this->config('static_metadata_records.settings')
      ->set('dc_field_selection', 'field_dc')
      ->save();
    $node = $this->createItem();
    $this->worker->processItem($this->item($node->id(), 5));

    $this->assertLogged('Failed to generate JWT token.');
    // The token is generated as the queued user, who is then switched back.
    $uids = $this->container->get('state')->get(JwtGenerateSubscriber::UIDS);
    $this->assertSame([5], $uids);
    $this->assertSame(0, (int) $this->container->get('current_user')->id());
    $this->assertRecordsUnchanged($node);
  }

  /**
   * Tests processing with neither destination field configured.
   */
  public function testNoFieldsConfigured(): void {
    $this->configureJwtKey();
    $node = $this->createItem();
    $this->worker->processItem($this->item($node->id(), 5));

    $this->assertLogged('No DC or MODS fields configured.');
    $this->assertLogged("Finished processing node {$node->id()}.");
    $this->assertSame(0, (int) $this->container->get('current_user')->id());
    $this->assertRecordsUnchanged($node);
  }

  /**
   * Tests that a failed OAI-PMH request is logged and leaves the node as is.
   */
  public function testFailedRequest(): void {
    $this->configureJwtKey();
    $this->config('static_metadata_records.settings')
      ->set('dc_field_selection', 'field_dc')
      ->set('mods_field_selection', 'field_mods')
      ->save();
    $node = $this->createItem();
    $this->worker->processItem($this->item($node->id(), '5'));

    $this->assertLogged("Exception in DC Records for node {$node->id()}.");
    $this->assertLogged("Exception in MODS Records for node {$node->id()}.");
    $this->assertLogged("Extraction failed for node {$node->id()}.");
    $this->assertSame([5], $this->container->get('state')->get(JwtGenerateSubscriber::UIDS));
    $this->assertSame(0, (int) $this->container->get('current_user')->id());
    $this->assertRecordsUnchanged($node);
  }

  /**
   * Tests a failed request with only the MODS field configured.
   */
  public function testFailedRequestModsOnly(): void {
    $this->configureJwtKey();
    $this->config('static_metadata_records.settings')
      ->set('mods_field_selection', 'field_mods')
      ->save();
    $node = $this->createItem();
    $this->worker->processItem($this->item($node->id(), 5));

    $messages = implode("\n", $this->getLogMessages());
    $this->assertStringNotContainsString('DC Records', $messages);
    $this->assertLogged("Exception in MODS Records for node {$node->id()}.");
    $this->assertLogged("Extraction failed for node {$node->id()}.");
    $this->assertRecordsUnchanged($node);
  }

  /**
   * Tests that an exception while processing is logged, not thrown.
   */
  public function testExceptionIsLogged(): void {
    $this->configureJwtKey();
    $this->config('static_metadata_records.settings')
      ->set('dc_field_selection', 'field_dc')
      ->save();
    $this->container->get('state')
      ->set(JwtGenerateSubscriber::FAIL, 'Signing failed');
    $node = $this->createItem();
    $this->worker->processItem($this->item($node->id(), 5));

    $this->assertLogged("Queue processing failed for node {$node->id()}: Signing failed");
    $this->assertSame(0, (int) $this->container->get('current_user')->id());
    $this->assertRecordsUnchanged($node);
  }

}
