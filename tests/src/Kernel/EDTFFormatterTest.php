<?php

namespace Drupal\Tests\controlled_access_terms\Kernel\Plugin\Field\FieldFormatter;

use Drupal\KernelTests\KernelTestBase;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\NodeType;
use Drupal\node\Entity\Node;
use Drupal\Core\Field\FieldStorageDefinitionInterface;

/**
 * Tests the EDTFFormatter field formatter.
 *
 * @group controlled_access_terms
 */
class EDTFFormatterTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'node',
    'field',
    'text',
    'user',
    'controlled_access_terms',
  ];

  /**
   * The node type for testing.
   *
   * @var \Drupal\node\Entity\NodeType
   */
  protected $nodeType;

  /**
   * The field storage configuration for the test field.
   *
   * @var \Drupal\field\Entity\FieldStorageConfig
   */
  protected $fieldStorage;

  /**
   * The field configuration for the test field.
   *
   * @var \Drupal\field\Entity\FieldConfig
   */
  protected $field;

  /**
   * The formatter being tested.
   *
   * @var \Drupal\controlled_access_terms\Plugin\Field\FieldFormatter\EDTFFormatter
   */
  protected $formatter;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Install necessary schemas.
    $this->installEntitySchema('node');
    $this->installEntitySchema('user');
    $this->installEntitySchema('field_storage_config');
    $this->installEntitySchema('field_config');
    $this->installSchema('node', ['node_access']);

    // Create a content type.
    $this->nodeType = NodeType::create([
      'type' => 'test_content',
      'name' => 'Test Content',
    ]);
    $this->nodeType->save();

    // Create EDTF field storage.
    $this->fieldStorage = FieldStorageConfig::create([
      'field_name' => 'field_edtf',
      'entity_type' => 'node',
      'type' => 'edtf',
      'cardinality' => FieldStorageDefinitionInterface::CARDINALITY_UNLIMITED,
    ]);
    $this->fieldStorage->save();

    // Attach field to content type.
    $this->field = FieldConfig::create([
      'field_storage' => $this->fieldStorage,
      'bundle' => $this->nodeType->id(),
      'label' => 'EDTF Field',
    ]);
    $this->field->save();

    // Configure display.
    \Drupal::service('entity_display.repository')->getViewDisplay('node', $this->nodeType->id(), 'default')
      ->setComponent('field_edtf', [
        'type' => 'edtf_default',
      ])
      ->save();
  }

  /**
   * Test formatter output returns a render array with various EDTF dates.
   */
  public function testFormatterOutput() {
    $node = Node::create([
      'type' => $this->nodeType->id(),
      'title' => 'Test EDTF Node',
      'field_edtf' => [
    // Single date.
        ['value' => '2023-10-15'],
    // Year interval.
        ['value' => '2023/2024'],
    // Date interval.
        ['value' => '2022-06-01/2023-12-31'],
      ],
    ]);
    $node->save();

    $build = $node->get('field_edtf')->view();
    $this->assertNotEmpty($build, 'Render array is not empty');
  }

  /**
   * Test EDTFFormatter date formatting method.
   *
   * @dataProvider edtfDateFormatProvider
   */
  public function testDateFormatting(string $input, string $expected) : void {
    // Create the formatter.
    $formatter = $this->container->get('plugin.manager.field.formatter')
      ->createInstance('edtf_default', [
        'field_definition' => $this->field,
        'settings' => [],
        'label' => '',
        'view_mode' => 'default',
        'third_party_settings' => [],
      ]);

    // Use reflection to access the protected formatDate method.
    $reflectionMethod = new \ReflectionMethod($formatter, 'formatDate');
    $reflectionMethod->setAccessible(TRUE);

    // Perform the formatting.
    $result = $reflectionMethod->invoke($formatter, $input);

    // Assert the result.
    $this->assertEquals($expected, $result,
      "Failed formatting for input: $input. Expected: $expected, Got: $result");
  }

  /**
   * Test formatting with year_format and BCE settings.
   *
   * @dataProvider edtfBceDateFormatProvider
   */
  public function testBceDateFormatting(array $settings, string $input, string $expected) : void {
    $formatter = $this->container->get('plugin.manager.field.formatter')
      ->createInstance('edtf_default', [
        'field_definition' => $this->field,
        'settings' => $settings,
        'label' => '',
        'view_mode' => 'default',
        'third_party_settings' => [],
      ]);

    $reflectionMethod = new \ReflectionMethod($formatter, 'formatDate');
    $reflectionMethod->setAccessible(TRUE);
    $result = (string) $reflectionMethod->invoke($formatter, $input);

    $this->assertEquals($expected, $result,
      "Failed formatting for input: $input. Expected: $expected, Got: $result");
  }

  /**
   * Data provider for year format and BCE date formatting tests.
   *
   * @return array
   *   Array of test inputs.
   */
  public static function edtfBceDateFormatProvider(): array {
    $bce = ['bce_format' => 'bce', 'bce_astronomical' => FALSE];
    $astro = ['bce_astronomical' => TRUE] + $bce;
    return [
      'Default keeps negative year' => [
        'settings' => [],
        'input' => '-1900',
        'expected' => '-1900',
      ],
      'Negative option keeps negative year' => [
        'settings' => ['bce_format' => 'negative'],
        'input' => '-1900',
        'expected' => '-1900',
      ],
      'BCE year' => [
        'settings' => $bce,
        'input' => '-1900',
        'expected' => '1900 BCE',
      ],
      'BCE year with leading zeros' => [
        'settings' => $bce,
        'input' => '-0050',
        'expected' => '50 BCE',
      ],
      'BCE full date' => [
        'settings' => $bce,
        'input' => '-1900-04-12',
        'expected' => '1900-04-12 BCE',
      ],
      'BCE middle endian spelled out' => [
        'settings' => $bce + [
          'date_order' => 'middle_endian',
          'date_separator' => 'space',
          'month_format' => 'mmmm',
          'day_format' => 'd',
        ],
        'input' => '-1900-04-02',
        'expected' => 'April 2 1900 BCE',
      ],
      'BCE uncertain year' => [
        'settings' => $bce,
        'input' => '-1900?',
        'expected' => '1900 BCE (year uncertain)',
      ],
      'BCE unspecified decade' => [
        'settings' => $bce,
        'input' => '-19XX',
        'expected' => 'Unknown year in the century of the 1900s BCE',
      ],
      'BCE three-digit year' => [
        'settings' => $bce,
        'input' => '-0500',
        'expected' => '500 BCE',
      ],
      'Astronomical BCE year' => [
        'settings' => $astro,
        'input' => '-1900',
        'expected' => '1901 BCE',
      ],
      'Astronomical BCE year with leading zeros' => [
        'settings' => $astro,
        'input' => '-0050',
        'expected' => '51 BCE',
      ],
      'Astronomical year zero' => [
        'settings' => $astro,
        'input' => '0000',
        'expected' => '1 BCE',
      ],
      'Astronomical year -1' => [
        'settings' => $astro,
        'input' => '-0001',
        'expected' => '2 BCE',
      ],
      'Astronomical BCE full date' => [
        'settings' => $astro,
        'input' => '-1900-04-12',
        'expected' => '1901-04-12 BCE',
      ],
      'Astronomical BCE unspecified decade left as entered' => [
        'settings' => $astro,
        'input' => '-19XX',
        'expected' => 'Unknown year in the century of the 1900s BCE',
      ],
      'Astronomical setting ignored with negative format' => [
        'settings' => ['bce_format' => 'negative', 'bce_astronomical' => TRUE],
        'input' => '-1900',
        'expected' => '-1900',
      ],
      'Astronomical CE year unaffected' => [
        'settings' => $astro,
        'input' => '1985',
        'expected' => '1985',
      ],
      'Two-digit year' => [
        'settings' => ['year_format' => 'yy'],
        'input' => '1985-04-12',
        'expected' => '85-04-12',
      ],
      'Four-digit year' => [
        'settings' => ['year_format' => 'y'],
        'input' => '1985-04-12',
        'expected' => '1985-04-12',
      ],
      'Two-digit BCE year' => [
        'settings' => $bce + ['year_format' => 'yy'],
        'input' => '-1985',
        'expected' => '85 BCE',
      ],
      'Hidden year drops BCE suffix' => [
        'settings' => $bce + ['year_format' => 'ny'],
        'input' => '-1985-04-12',
        'expected' => '04-12',
      ],
      'BCE with default conversion' => [
        'settings' => ['bce_format' => 'bce'],
        'input' => '-1900',
        'expected' => '1901 BCE',
      ],
      'Two-digit negative year' => [
        'settings' => ['year_format' => 'yy'],
        'input' => '-1985',
        'expected' => '-85',
      ],
      'Two-digit year with unspecified digits shows full year' => [
        'settings' => ['year_format' => 'yy'],
        'input' => '19XX',
        'expected' => 'Unknown year in the century of the 1900s',
      ],
      'Default negative year trims leading zeros' => [
        'settings' => [],
        'input' => '-0050',
        'expected' => '-50',
      ],
      'CE year unaffected by BCE option' => [
        'settings' => $bce,
        'input' => '1985-04-12',
        'expected' => '1985-04-12',
      ],
    ];
  }

  /**
   * Data provider for EDTF date formatting tests.
   *
   * @return array
   *   Array of test inputs.
   */
  public static function edtfDateFormatProvider(): array {
    return [
      // EDTF Level 0.
      'Date - complete' => [
        'input' => '1985-04-12',
        'expected' => '1985-04-12',
      ],
      'Date - reduced precision - year and month' => [
        'input' => '1985-04',
        'expected' => '1985-04',
      ],
      'Date - reduced precision - year' => [
        'input' => '1985',
        'expected' => '1985',
      ],
      'Date and time - local' => [
        'input' => '2024-10-15T12:00:00',
        'expected' => '2024-10-15 12:00:00',
      ],
      'Date and time - Z' => [
        'input' => '1985-04-12T23:20:30Z',
        'expected' => '1985-04-12 23:20:30Z',
      ],
      'Date and time - shift in hours' => [
        'input' => '1985-04-12T23:20:30+04',
        'expected' => '1985-04-12 23:20:30+04',
      ],
      'Date and time - shift in hours and minutes' => [
        'input' => '1985-04-12T23:20:30+04:30',
        'expected' => '1985-04-12 23:20:30+04:30',
      ],

      // EDTF level 1.
      'Uncertain year' => [
        'input' => '1984?',
        'expected' => '1984 (year uncertain)',
      ],
      'Uncertain year and month' => [
        'input' => '2024-10%',
        'expected' => '2024-10 (year and month uncertain; year and month approximate)',
      ],
      'Approximate year' => [
        'input' => '1984~',
        'expected' => '1984 (year approximate)',
      ],
      'Approximate year and month' => [
        'input' => '2024-10~',
        'expected' => '2024-10 (year and month approximate)',
      ],
      'Year and month' => [
        'input' => '2024-10',
        'expected' => '2024-10',
      ],
      'Unspecified digits from right' => [
        'input' => '198X',
        'expected' => 'Unknown year in the decade of the 1980s',
      ],

      // Invalid/edge cases.
      'Empty input' => [
        'input' => '',
        'expected' => '',
      ],
      'Invalid date format' => [
        'input' => 'invalid-date',
        'expected' => '',
      ],
      'Invalid (date-like)' => [
        'input' => '1900s',
        'expected' => '',
      ],
    ];
  }

}
