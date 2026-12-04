<?php

namespace Drupal\Tests\static_metadata_records\Kernel;

use Drupal\node\Entity\Node;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;

/**
 * Tests static_metadata_records_exclude_node() and its settings.
 *
 * @group static_metadata_records
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
class ExclusionRulesTest extends StaticMetadataRecordsKernelTestBase {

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
    'taxonomy',
    'static_metadata_records',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('taxonomy_term');
    Vocabulary::create(['vid' => 'models', 'name' => 'Models'])->save();
    $this->addField('field_genre', 'string');
    $this->addField('field_model', 'entity_reference', 'islandora_object', [
      'target_type' => 'taxonomy_term',
    ]);
  }

  /**
   * Sets the exclusion settings.
   *
   * @param array $types
   *   The excluded content types, as the settings form stores them.
   * @param string $field
   *   The field machine name.
   * @param string $value
   *   The field value.
   */
  protected function setExclusion(array $types, string $field = '', string $value = ''): void {
    $this->config('static_metadata_records.settings')
      ->set('excluded_content_types', $types)
      ->set('excluded_field_machine_name', $field)
      ->set('excluded_field_value', $value)
      ->save();
  }

  /**
   * Creates a repository item.
   *
   * @param array $values
   *   Extra field values.
   *
   * @return int
   *   The node ID.
   */
  protected function createItem(array $values = []): int {
    $node = Node::create($values + [
      'type' => 'islandora_object',
      'title' => 'Item',
    ]);
    $node->save();
    return (int) $node->id();
  }

  /**
   * Creates a term in the models vocabulary.
   *
   * @param string $name
   *   The term name.
   *
   * @return int
   *   The term ID.
   */
  protected function createModel(string $name): int {
    $term = Term::create(['vid' => 'models', 'name' => $name]);
    $term->save();
    return (int) $term->id();
  }

  /**
   * Tests that a missing node is excluded.
   */
  public function testMissingNode(): void {
    $this->assertTrue(static_metadata_records_exclude_node(999));
  }

  /**
   * Tests that nothing is excluded with the default settings.
   */
  public function testDefaults(): void {
    $this->assertFalse(static_metadata_records_exclude_node($this->createItem()));
  }

  /**
   * Tests that only the checked content types are excluded.
   *
   * The settings form stores unchecked content types as '0'.
   */
  public function testUncheckedTypesNotExcluded(): void {
    $this->setExclusion(['islandora_object' => '0', 'page' => 'page'], 'field_genre', 'Map');
    $this->assertFalse(static_metadata_records_exclude_node($this->createItem(['field_genre' => 'Map'])));
  }

  /**
   * Tests an excluded content type without a field name or value.
   */
  public function testIncompleteSettingsExcludeType(): void {
    $this->setExclusion(['islandora_object' => 'islandora_object'], 'field_genre');
    $nid = $this->createItem();
    $this->assertTrue(static_metadata_records_exclude_node($nid));
    $this->assertLogged("Content type 'islandora_object' is selected for exclusion, but field name or value is missing in config. Skipping node $nid.");
  }

  /**
   * Tests a configured field that the content type does not have.
   */
  public function testMissingFieldExcludes(): void {
    $this->setExclusion(['islandora_object' => 'islandora_object'], 'field_missing', 'Map');
    $nid = $this->createItem();
    $this->assertTrue(static_metadata_records_exclude_node($nid));
    $this->assertLogged("Node $nid does not have the required field 'field_missing' for exclusion check. Skipping.");
  }

  /**
   * Tests matching on a plain field value.
   */
  public function testPlainFieldValue(): void {
    $this->setExclusion(['islandora_object' => 'islandora_object'], 'field_genre', 'Map');
    $this->assertTrue(static_metadata_records_exclude_node($this->createItem(['field_genre' => 'Map'])));
    $this->assertFalse(static_metadata_records_exclude_node($this->createItem(['field_genre' => 'Photograph'])));
    $this->assertFalse(static_metadata_records_exclude_node($this->createItem(['field_genre' => 'map'])));
    $this->assertFalse(static_metadata_records_exclude_node($this->createItem()));
  }

  /**
   * Tests matching on the label of a referenced term.
   */
  public function testReferencedTermLabel(): void {
    $this->setExclusion(['islandora_object' => 'islandora_object'], 'field_model', 'Collection');
    $collection = $this->createModel('Collection');
    $image = $this->createModel('Image');

    $this->assertTrue(static_metadata_records_exclude_node($this->createItem(['field_model' => $collection])));
    $this->assertFalse(static_metadata_records_exclude_node($this->createItem(['field_model' => $image])));
    $this->assertFalse(static_metadata_records_exclude_node($this->createItem()));
  }

  /**
   * Tests that a reference to a deleted term does not match or fail.
   */
  public function testDeletedReferencedTerm(): void {
    $this->setExclusion(['islandora_object' => 'islandora_object'], 'field_model', 'Collection');
    $tid = $this->createModel('Collection');
    $nid = $this->createItem(['field_model' => $tid]);
    Term::load($tid)->delete();
    $this->container->get('entity_type.manager')->getStorage('node')
      ->resetCache([$nid]);
    $this->assertFalse(static_metadata_records_exclude_node($nid));
  }

}
