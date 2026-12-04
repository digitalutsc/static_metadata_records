<?php

namespace Drupal\Tests\static_metadata_records\Functional;

use Drupal\Tests\BrowserTestBase;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;

/**
 * Tests the settings form at /admin/config/search/static-metadata-config.
 *
 * @group static_metadata_records
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
class MetadataConfigFormTest extends BrowserTestBase {

  /**
   * The settings form path.
   */
  const PATH = '/admin/config/search/static-metadata-config';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'node',
    'field',
    'text',
    'filter',
    'user',
    'static_metadata_records',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    NodeType::create([
      'type' => 'islandora_object',
      'name' => 'Repository Item',
    ])->save();
    NodeType::create(['type' => 'page', 'name' => 'Basic page'])->save();

    $fields = [
      'field_dc_record' => ['string_long', 'islandora_object', 'DC record'],
      'field_mods_record' => ['string_long', 'islandora_object', 'MODS record'],
      'field_model' => ['string', 'islandora_object', 'Model'],
      'field_page_notes' => ['string_long', 'page', 'Page notes'],
    ];
    foreach ($fields as $name => [$type, $bundle, $label]) {
      FieldStorageConfig::create([
        'field_name' => $name,
        'entity_type' => 'node',
        'type' => $type,
      ])->save();
      FieldConfig::create([
        'field_name' => $name,
        'entity_type' => 'node',
        'bundle' => $bundle,
        'label' => $label,
      ])->save();
    }
  }

  /**
   * Tests who can reach the form.
   */
  public function testAccess(): void {
    $this->drupalGet(self::PATH);
    $this->assertSession()->statusCodeEquals(403);

    $this->drupalLogin($this->drupalCreateUser(['access content']));
    $this->drupalGet(self::PATH);
    $this->assertSession()->statusCodeEquals(403);

    $this->drupalLogin($this->drupalCreateUser([
      'administer site configuration',
      'access administration pages',
    ]));
    $this->drupalGet('/admin/config/search');
    $this->assertSession()->linkByHrefExists(self::PATH);
    $this->drupalGet(self::PATH);
    $this->assertSession()->statusCodeEquals(200);
  }

  /**
   * Tests the form's defaults and options.
   */
  public function testForm(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer site configuration']));
    $this->drupalGet(self::PATH);
    $session = $this->assertSession();

    $session->checkboxNotChecked('enable_hooks');
    foreach (['dc_field_selection', 'mods_field_selection'] as $select) {
      // Only the repository item's Plain text (long) fields are offered.
      $session->optionExists($select, 'field_dc_record');
      $session->optionExists($select, 'field_mods_record');
      $session->optionNotExists($select, 'field_model');
      $session->optionNotExists($select, 'field_page_notes');
      $session->fieldValueEquals($select, '');
    }
    $session->pageTextContains('DC record (field_dc_record)');
    $session->checkboxNotChecked('excluded_content_types[islandora_object]');
    $session->checkboxNotChecked('excluded_content_types[page]');
    $session->fieldValueEquals('excluded_field_machine_name', '');
    $session->fieldValueEquals('excluded_field_value', '');
  }

  /**
   * Tests saving the settings and using them for exclusion.
   */
  public function testSave(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer site configuration']));
    $this->drupalGet(self::PATH);
    $this->submitForm([
      'enable_hooks' => TRUE,
      'dc_field_selection' => 'field_dc_record',
      'mods_field_selection' => 'field_mods_record',
      'excluded_content_types[islandora_object]' => TRUE,
      'excluded_field_machine_name' => 'field_model',
      'excluded_field_value' => 'Collection',
    ], 'Save configuration');
    $this->assertSession()->pageTextContains('The configuration options have been saved.');

    $config = $this->config('static_metadata_records.settings');
    $this->assertTrue($config->get('enable_hooks'));
    $this->assertSame('field_dc_record', $config->get('dc_field_selection'));
    $this->assertSame('field_mods_record', $config->get('mods_field_selection'));
    $this->assertSame('field_model', $config->get('excluded_field_machine_name'));
    $this->assertSame('Collection', $config->get('excluded_field_value'));
    $this->assertSame(['islandora_object'], array_values(array_filter($config->get('excluded_content_types'))));

    // The saved values are shown when the form is opened again.
    $this->drupalGet(self::PATH);
    $session = $this->assertSession();
    $session->checkboxChecked('enable_hooks');
    $session->fieldValueEquals('dc_field_selection', 'field_dc_record');
    $session->fieldValueEquals('mods_field_selection', 'field_mods_record');
    $session->checkboxChecked('excluded_content_types[islandora_object]');
    $session->checkboxNotChecked('excluded_content_types[page]');
    $session->fieldValueEquals('excluded_field_machine_name', 'field_model');
    $session->fieldValueEquals('excluded_field_value', 'Collection');

    // The saved settings exclude a collection but not an image, nor a page.
    $collection = Node::create([
      'type' => 'islandora_object',
      'title' => 'A collection',
      'field_model' => 'Collection',
    ]);
    $collection->save();
    $image = Node::create([
      'type' => 'islandora_object',
      'title' => 'An image',
      'field_model' => 'Image',
    ]);
    $image->save();
    $page = Node::create(['type' => 'page', 'title' => 'A page']);
    $page->save();
    $this->assertTrue(static_metadata_records_exclude_node($collection->id()));
    $this->assertFalse(static_metadata_records_exclude_node($image->id()));
    $this->assertFalse(static_metadata_records_exclude_node($page->id()));

    // Unchecking everything and clearing the fields saves empty settings.
    $this->submitForm([
      'enable_hooks' => FALSE,
      'dc_field_selection' => '',
      'mods_field_selection' => '',
      'excluded_content_types[islandora_object]' => FALSE,
      'excluded_field_machine_name' => '',
      'excluded_field_value' => '',
    ], 'Save configuration');
    $config = $this->config('static_metadata_records.settings');
    $this->assertFalse($config->get('enable_hooks'));
    $this->assertSame('', $config->get('dc_field_selection'));
    $this->assertSame([], array_filter($config->get('excluded_content_types')));
  }

}
