<?php

namespace Drupal\Tests\static_metadata_records\Kernel;

use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;
use Drupal\Tests\user\Traits\UserCreationTrait;

/**
 * Tests which node saves the insert and update hooks queue.
 *
 * @group static_metadata_records
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
class NodeHooksTest extends StaticMetadataRecordsKernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->addField('field_model', 'string');
    $this->setCurrentUser($this->createUserWithId(5));
  }

  /**
   * Enables the hooks.
   */
  protected function enableHooks(): void {
    $this->config('static_metadata_records.settings')
      ->set('enable_hooks', TRUE)
      ->save();
  }

  /**
   * Creates and saves a node.
   *
   * @param string $type
   *   The content type.
   * @param string|null $model
   *   The field_model value.
   *
   * @return \Drupal\node\NodeInterface
   *   The saved node.
   */
  protected function createNode(string $type = 'islandora_object', ?string $model = NULL): NodeInterface {
    $values = ['type' => $type, 'title' => 'Node'];
    if ($model !== NULL && $type === 'islandora_object') {
      $values['field_model'] = $model;
    }
    $node = Node::create($values);
    $node->save();
    return $node;
  }

  /**
   * Tests that nothing is queued with the default settings.
   */
  public function testHooksDisabledByDefault(): void {
    $node = $this->createNode();
    $node->setTitle('Changed')->save();
    $this->assertSame([], $this->getQueuedData());
    $this->assertLogged('enable hooks is disabled');
  }

  /**
   * Tests that a new repository item is queued for the current user.
   */
  public function testInsertQueuesNode(): void {
    $this->enableHooks();
    $node = $this->createNode();

    $queued = $this->getQueuedData();
    $this->assertCount(1, $queued);
    $this->assertEquals($node->id(), $queued[0]->nid);
    $this->assertEquals(5, $queued[0]->uid);
  }

  /**
   * Tests that an updated repository item is queued again.
   */
  public function testUpdateQueuesNode(): void {
    $this->enableHooks();
    $node = $this->createNode();
    $node->setTitle('Changed')->save();

    $queued = $this->getQueuedData();
    $this->assertCount(2, $queued);
    $this->assertEquals($node->id(), $queued[1]->nid);
    $this->assertEquals(5, $queued[1]->uid);
  }

  /**
   * Tests that other content types are not queued.
   */
  public function testOtherContentTypeIgnored(): void {
    $this->enableHooks();
    $node = $this->createNode('page');
    $node->setTitle('Changed')->save();
    $this->assertSame([], $this->getQueuedData());
  }

  /**
   * Tests that the queue worker's own save does not queue the node again.
   */
  public function testSaveFlagSkipsUpdate(): void {
    $this->enableHooks();
    $node = $this->createNode();
    $this->container->get('queue')->get(self::QUEUE)->deleteQueue();

    $node->save_flag = TRUE;
    $node->setTitle('Changed')->save();
    $this->assertSame([], $this->getQueuedData());
  }

  /**
   * Tests that items matching the exclusion settings are not queued.
   */
  public function testExcludedNodeNotQueued(): void {
    $this->enableHooks();
    $this->config('static_metadata_records.settings')
      ->set('excluded_content_types', ['islandora_object'])
      ->set('excluded_field_machine_name', 'field_model')
      ->set('excluded_field_value', 'Collection')
      ->save();

    $collection = $this->createNode('islandora_object', 'Collection');
    $collection->setTitle('Changed')->save();
    $this->assertSame([], $this->getQueuedData());

    $image = $this->createNode('islandora_object', 'Image');
    $queued = $this->getQueuedData();
    $this->assertCount(1, $queued);
    $this->assertEquals($image->id(), $queued[0]->nid);
  }

}
