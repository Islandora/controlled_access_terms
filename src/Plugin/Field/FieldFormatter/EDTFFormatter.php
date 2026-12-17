<?php

namespace Drupal\controlled_access_terms\Plugin\Field\FieldFormatter;

use Drupal\Core\Field\FormatterBase;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\controlled_access_terms\EDTFUtils;

/**
 * Plugin implementation of the 'TextEDTFFormatter'.
 *
 * Only supports EDTF through level 1.
 *
 * @FieldFormatter(
 *   id = "edtf_default",
 *   label = @Translation("Default EDTF formatter"),
 *   field_types = {
 *     "edtf"
 *   }
 * )
 */
class EDTFFormatter extends FormatterBase {

  /**
   * Various delimiters.
   *
   * @var array
   */
  private const DELIMITERS = [
    'dash'   => '-',
    'stroke' => '/',
    'period' => '.',
    'space'  => ' ',
  ];

  /**
   * {@inheritdoc}
   */
  public static function defaultSettings() {
    return [
    // ISO 8601 bias.
      'date_separator' => 'dash',
      'date_order' => 'big_endian',
      'year_format' => 'y',
      'month_format' => 'mm',
      'day_format' => 'dd',
      'bce_format' => 'negative',
      'bce_astronomical' => TRUE,
    ] + parent::defaultSettings();
  }

  /**
   * {@inheritdoc}
   */
  public function settingsForm(array $form, FormStateInterface $form_state) {
    $form['date_separator'] = [
      '#title' => $this->t('Date Separator'),
      '#type' => 'select',
      '#description' => $this->t("Select the separator between date elements."),
      '#default_value' => $this->getSetting('date_separator'),
      '#options' => [
        'dash' => $this->t("Dash '-'"),
        'stroke' => $this->t("Stroke '/'"),
        'period' => $this->t("Period '.'"),
        'space' => $this->t("Space ' '"),
      ],
    ];

    $form['date_order'] = [
      '#title' => $this->t('Date Order'),
      '#type' => 'select',
      '#description' => $this->t("Select the separator between date elements."),
      '#default_value' => $this->getSetting('date_order'),
      '#options' => [
        'big_endian' => $this->t('Big-endian (year, month, day)'),
        'little_endian' => $this->t('Little-endian (day, month, year)'),
        'middle_endian' => $this->t('Middle-endian (month, day, year)'),
      ],
    ];

    $form['month_format'] = [
      '#title' => $this->t('Month Format'),
      '#type' => 'select',
      '#default_value' => $this->getSetting('month_format'),
      '#options' => [
        'nm' => $this->t('Do not show Month'),
        'mm' => $this->t('two-digit month, e.g. 04'),
        'm' => $this->t('one-digit month for months below 10, e.g. 4'),
        'mmm' => $this->t('three-letter abbreviation for month, Apr'),
        'mmmm' => $this->t('month spelled out in full, e.g. April'),
        'num_seasonal' => $this->t('numbered months (e.g. 01) and seasons spelled out in full (e.g. Spring)'),
      ],
    ];
    $form['day_format'] = [
      '#title' => $this->t('Day Format'),
      '#type' => 'select',
      '#default_value' => $this->getSetting('day_format'),
      '#options' => [
        'nd'  => $this->t('Do not show day'),
        'dd' => $this->t('two-digit day of the month, e.g. 02'),
        'd' => $this->t('one-digit day of the month for days below 10, e.g. 2'),
      ],
    ];
    $form['year_format'] = [
      '#title' => $this->t('Year Format'),
      '#type' => 'select',
      '#default_value' => $this->getSetting('year_format'),
      '#options' => [
        'ny'  => $this->t('Do not show year'),
        'yy' => $this->t('two-digit representation of the year, e.g. 20'),
        'y' => $this->t('four-digit representation of the year, e.g. 2020'),
      ],
    ];
    $form['bce_format'] = [
      '#title' => $this->t('BCE Date Format'),
      '#type' => 'select',
      '#description' => $this->t('Select how years before the Common Era (negative EDTF years) are displayed.'),
      '#default_value' => $this->getSetting('bce_format'),
      '#options' => [
        'negative' => $this->t('Negative year, e.g. -1900'),
        'bce' => $this->t('Year followed by BCE, e.g. 1900 BCE'),
      ],
    ];
    $form['bce_astronomical'] = [
      '#title' => $this->t('Convert from astronomical year numbering'),
      '#type' => 'checkbox',
      '#description' => $this->t('EDTF follows ISO 8601, where year 0000 is 1 BCE and -1900 is 1901 BCE. Check this to add one year when displaying BCE dates (-1900 shows as 1901 BCE, 0000 as 1 BCE). Leave unchecked to show the number as entered (-1900 shows as 1900 BCE).'),
      '#default_value' => $this->getSetting('bce_astronomical'),
      '#states' => [
        'visible' => [
          ':input[name$="[settings][bce_format]"]' => ['value' => 'bce'],
        ],
      ],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function settingsSummary() {
    $summary = [];
    $example_date = $this->formatDate('1996-04-22');
    $summary[] = $this->t('Date Format Example: @date', ['@date' => $example_date]);
    if ($this->getSetting('bce_format') === 'bce') {
      $summary[] = $this->t('BCE Date Example (-1900): @date', ['@date' => $this->formatDate('-1900')]);
    }
    return $summary;
  }

  /**
   * {@inheritdoc}
   */
  public function viewElements(FieldItemListInterface $items, $langcode) {
    $element = [];

    foreach ($items as $delta => $item) {
      // Interval.
      if (strpos($item->value, '/') !== FALSE) {
        [$begin, $end] = explode('/', $item->value);

        if (empty($begin) || $begin === '..') {
          $formatted_begin = "open start";
        }
        else {
          $formatted_begin = $this->formatDate($begin);
        }

        if (empty($end) || $end === '..') {
          $formatted_end = "open end";
        }
        else {
          $formatted_end = $this->formatDate($end);
        }

        $element[$delta] = [
          '#markup' => $this->t('@begin to @end', [
            '@begin' => $formatted_begin,
            '@end' => $formatted_end,
          ]),
        ];
        continue;
      }
      // Sets.
      if (strpos($item->value, '[') !== FALSE || strpos($item->value, '{') !== FALSE) {
        $set_qualifier = (strpos($item->value, '[') !== FALSE) ? $this->t('one of the dates:') : $this->t('all of the dates:');
        $formatted_dates = [];
        foreach (explode(',', trim($item->value, '{}[] ')) as $date) {
          $date_range = explode('..', $date);
          switch (count($date_range)) {
            case 1:
              $formatted_dates[] = $this->formatDate($date);
              break;

            case 2:
              if (empty($date_range[0])) {
                $formatted_dates[] = $this->t('@date or some earlier date', [
                  '@date' => $this->formatDate($date_range[1]),
                ]);
              }
              elseif (empty($date_range[1])) {
                $formatted_dates[] = $this->t('@date or some later date', [
                  '@date' => $this->formatDate($date_range[0]),
                ]);
              }
              else {
                $formatted_dates[] = $this->t('@date_begin until @date_end', [
                  '@date_begin' => $this->formatDate($date_range[0]),
                  '@date_end' => $this->formatDate($date_range[1]),
                ]);
              }
              break;
          }
        }
        $element[$delta] = [
          '#markup' => $this->t('@qualifier @list', [
            '@qualifier' => $set_qualifier,
            '@list' => implode(', ', $formatted_dates),
          ]),
        ];
        continue;
      }

      $element[$delta] = [
        '#markup' => $this->formatDate($item->value),
      ];
    }
    return $element;
  }

  /**
   * Create a date format string.
   *
   * @param string $edtf_text
   *   The date to format.
   *
   * @return string
   *   The date in EDTF format.
   */
  protected function formatDate($edtf_text) {

    $settings = $this->getSettings();

    // Separate into date and time components.
    $date_time = explode('T', $edtf_text);

    // Formatted versions of the date elements.
    $year = '';
    $month = '';
    $day = '';

    // Flag to keep track of the seasons.
    $is_seasonal = FALSE;

    // Flag to keep track of BCE (negative) years displayed with a suffix.
    $show_bce_suffix = FALSE;

    preg_match(EDTFUtils::DATE_PARSE_REGEX, $date_time[0], $parsed_date);

    // Expand the year if the Year Exponent exists.
    if (array_key_exists(EDTFUtils::YEAR_EXPONENT, $parsed_date) && !empty($parsed_date[EDTFUtils::YEAR_EXPONENT])) {
      $parsed_date[EDTFUtils::YEAR_BASE] = EDTFUtils::expandYear($parsed_date[EDTFUtils::YEAR_FULL], $parsed_date[EDTFUtils::YEAR_BASE], $parsed_date[EDTFUtils::YEAR_EXPONENT]);
    }

    // Unspecified.
    $unspecified = [
      'fullyear' => FALSE,
      'year' => FALSE,
      'century' => FALSE,
      'decade' => FALSE,
      'month' => FALSE,
      'day' => FALSE,
    ];
    $unspecified_count = 0;

    if (array_key_exists(EDTFUtils::YEAR_BASE, $parsed_date)) {
      if (strpos($parsed_date[EDTFUtils::YEAR_BASE], 'XXXX') !== FALSE) {
        $unspecified['fullyear'] = TRUE;
        $unspecified_count++;
      }
      elseif (strpos($parsed_date[EDTFUtils::YEAR_BASE], 'XXX') !== FALSE) {
        $unspecified['century'] = TRUE;
        $unspecified_count++;
      }
      elseif (strpos($parsed_date[EDTFUtils::YEAR_BASE], 'XX') !== FALSE) {
        $unspecified['decade'] = TRUE;
        $unspecified_count++;
      }
      elseif (strpos($parsed_date[EDTFUtils::YEAR_BASE], 'X') !== FALSE) {
        $unspecified['year'] = TRUE;
        $unspecified_count++;
      }

      $year = $parsed_date[EDTFUtils::YEAR_BASE];
    }

    if (array_key_exists(EDTFUtils::MONTH, $parsed_date)) {
      // Determining whether the month is seasonal.
      $int_month_value = intval($parsed_date[EDTFUtils::MONTH]);
      $is_seasonal = ($int_month_value >= 21) && ($int_month_value <= 41);

      if (strpos($parsed_date[EDTFUtils::MONTH], 'X') !== FALSE) {
        $unspecified['month'] = TRUE;
        $unspecified_count++;
      }
      // Spell out seasons in full, keep the regular months (1-12) as numbers.
      elseif ($is_seasonal && $settings['month_format'] === 'num_seasonal') {
        $month = EDTFUtils::MONTHS_MAP[$parsed_date[EDTFUtils::MONTH]]['mmmm'];
      }
      elseif ($settings['month_format'] === 'mmm' || $settings['month_format'] === 'mmmm') {
        $month = EDTFUtils::MONTHS_MAP[$parsed_date[EDTFUtils::MONTH]][$settings['month_format']];
      }
      elseif ($settings['month_format'] === 'm') {
        $month = ltrim($parsed_date[EDTFUtils::MONTH], ' 0');
      }
      elseif ($settings['month_format'] == 'nm') {
        $month = "";
      }
      // IF 'mm', do nothing, it is already in this format.
      else {
        $month = $parsed_date[EDTFUtils::MONTH];
      }
    }

    if (array_key_exists(EDTFUtils::DAY, $parsed_date)) {
      if (strpos($parsed_date[EDTFUtils::DAY], 'X') !== FALSE) {
        $unspecified['day'] = TRUE;
        $unspecified_count++;
      }
      elseif ($settings['day_format'] === 'd') {
        $day = ltrim($parsed_date[EDTFUtils::DAY], ' 0');
      }
      elseif ($settings['day_format'] == "nd") {
        $day = "";
      }
      else {
        $day = $parsed_date[EDTFUtils::DAY];
      }
    }

    if (array_key_exists(EDTFUtils::YEAR_BASE, $parsed_date)) {
      // Display negative years as "1900 BCE" instead of "-1900" if requested.
      if (($settings['bce_format'] ?? 'negative') === 'bce') {
        $year_base = $parsed_date[EDTFUtils::YEAR_BASE];
        $astronomical = !empty($settings['bce_astronomical']);
        $is_negative = strpos($year_base, '-') === 0;
        // In astronomical numbering year 0000 is 1 BCE.
        $is_year_zero = $astronomical && preg_match('/^0+$/', $year_base);

        if ($is_negative || $is_year_zero) {
          $year_base = ltrim($year_base, '-');
          // Shift by one year (-1900 => 1901 BCE). Years with unspecified
          // digits (e.g. -19XX) are left as entered.
          if ($astronomical && strpos($year_base, 'X') === FALSE) {
            $year_base = str_pad(strval(intval($year_base) + 1), strlen($year_base), '0', STR_PAD_LEFT);
          }
          $parsed_date[EDTFUtils::YEAR_BASE] = $year_base;
          $show_bce_suffix = $settings['year_format'] != 'ny';
        }
      }

      if ($settings['year_format'] == 'ny') {
        $year = '';
      }
      else {
        // Trim leading zeros after the sign, so -0050 becomes -50.
        $year_digits = $parsed_date[EDTFUtils::YEAR_BASE];
        $sign = strpos($year_digits, '-') === 0 ? '-' : '';
        $year = ltrim(ltrim($year_digits, '-'), '0');
        // A two-digit year only makes sense when every digit is known.
        if ($settings['year_format'] == 'yy' && strpos($year, 'X') === FALSE) {
          $year = substr($year, -2);
        }
        $year = $sign . $year;
      }
    }

    // Replace Xs with 0s and format date parts.
    if ($unspecified_count > 0) {
      if (strpos($year, 'X') !== FALSE) {
        $year = str_replace('X', '0', $year) . 's';
      }

      if ($unspecified['fullyear']) {
        $year = 'unknown year';
      }
      elseif ($unspecified['year']) {
        $year = "unknown year in the decade of the $year";
      }
      elseif ($unspecified['decade']) {
        $year = "unknown year in the century of the $year";
      }
      elseif ($unspecified['century']) {
        $year = "unknown year in the millennium of the $year";
      }
      if ($unspecified['month']) {
        $month = 'unknown month';
      }
      if ($unspecified['day']) {
        $day = 'unknown day';
      }
    }

    // Put the parts back together.
    if ($settings['date_order'] === 'little_endian') {
      $parts_in_order = [$day, $month, $year];
    }
    elseif ($settings['date_order'] === 'middle_endian') {
      $parts_in_order = [$month, $day, $year];
    }
    else {
      // Big Endian by default.
      $parts_in_order = [$year, $month, $day];
    }

    // Special cases for middle endian dates with spaces and months spelled out.
    // Full dates will have a comma before the year, like January 1, 1999.
    // Dates with Xs in them will be written out more verbosely.
    $d = intval($day);
    $day_suffix = date('S', mktime(1, 1, 1, 1, ((($d >= 10) + ($d >= 20) + ($d == 0)) * 10 + $d % 10)));
    if ($settings['date_order'] === 'middle_endian' &&
        !preg_match('/\d/', $month) &&
        self::DELIMITERS[$settings['date_separator']] == ' ' &&
        count(array_filter([$month, $day])) > 0) {
      // Unknown year only.
      if (!$unspecified['day'] && !$unspecified['month'] && $unspecified_count === 1) {
        $formatted_date = $this->t("@md, of an @year", [
          "@md" => trim("$month $day"),
          "@year" => $year,
        ]);
      }
      // Unknown month only.
      elseif ($unspecified['month'] && $unspecified_count === 1) {
        if ($day !== '') {
          $day .= "$day_suffix day of an";
        }
        $formatted_date = $this->t("@dm, in @year", [
          "@dm" => trim("$day $month"),
          "@year" => $year,
        ]);
      }
      // Unknown day only.
      elseif ($unspecified['day'] && $unspecified_count === 1) {
        $formatted_date = $this->t("@day in @month, @year", [
          "@day" => $day,
          "@month" => $month,
          "@year" => $year,
        ]);
      }
      // Unknown year and month only.
      elseif (!$unspecified['day'] && $unspecified_count === 2) {
        if ($day !== '') {
          $day .= "$day_suffix day of an";
        }
        if ($year == 'unknown year') {
          $formatted_date = $this->t("@day @month, in an @year", [
            "@day" => $day,
            "@month" => $month,
            "@year" => $year,
          ]);
        }
        else {
          $formatted_date = $this->t("@dm, in the @year", [
            "@dm" => trim("$day $month"),
            "@year" => str_replace('unknown year in the ', '', $year),
          ]);
        }
      }
      // Unknown year and day only.
      elseif (!$unspecified['month'] && $unspecified_count === 2) {
        if ($year == 'unknown year') {
          $formatted_date = $this->t("@day in @month, in an @year", [
            "@day" => $day,
            "@month" => $month,
            "@year" => $year,
          ]);
        }
        else {
          $formatted_date = $this->t("@day in @month, in the @year", [
            "@day" => $day,
            "@month" => $month,
            "@year" => str_replace('unknown year in the ', '', $year),
          ]);
        }
      }
      // Unknown day and month only.
      elseif ($unspecified['day'] && $unspecified['month'] && $unspecified_count === 2) {
        $formatted_date = $this->t("Unknown date, in @year", [
          "@year" => $year,
        ]);
      }
      // Unknown year, month, and day.
      elseif ($unspecified_count === 3) {
        if ($year == 'unknown year') {
          $formatted_date = $this->t("Unknown day, month, and year");
        }
        else {
          $formatted_date = $this->t("Unknown date, in the @year", [
            "@year" => str_replace('unknown year in the ', '', $year),
          ]);
        }
      }
      // No unknown segments.
      // Adds a comma after the month & day.
      else {
        $formatted_date = $this->t("@md, @year", [
          "@md" => trim("$month $day"),
          "@year" => $year,
        ]);
      }
    }
    // Change the display format to be always (month [space] year).
    // If month is seasonal and the user has selected 'num_seasonal'.
    if ($is_seasonal && $settings['month_format'] === 'num_seasonal') {
      $space = self::DELIMITERS['space'];
      $formatted_date = $this->t("@date", [
        "@date" => implode($space, array_filter([$month, $year])),
      ]);
    }
    else {
      $date_separator = self::DELIMITERS[$settings['date_separator']];
      $formatted_date = $this->t("@date", [
        "@date" => implode($date_separator, array_filter($parts_in_order)),
      ]);
    }


    // Capitalize first letter for unknown dates.
    if ($unspecified_count > 0) {
      $formatted_date = ucfirst($formatted_date);
    }

    // Time.
    // @todo Add time formatting options.
    if (array_key_exists(1, $date_time) && !empty($date_time[1])) {
      $formatted_date .= ' ' . $date_time[1];
    }

    // Add the BCE suffix after the whole date and time, e.g. 1900-04-12 BCE.
    if ($show_bce_suffix) {
      $formatted_date = $this->t('@date BCE', ['@date' => $formatted_date]);
    }

    // Qualified.
    // This is ugly and terrible, but I'm out of ideas for simplifying it.
    $qualifiers = [
      'uncertain' => [],
      'approximate' => [],
    ];
    if (array_key_exists(EDTFUtils::QUALIFIER_YEAR, $parsed_date) && !empty($parsed_date[EDTFUtils::QUALIFIER_YEAR])) {
      switch ($parsed_date[EDTFUtils::QUALIFIER_YEAR]) {
        case '?':
          $qualifiers['uncertain']['year'] = TRUE;
          break;

        case '~':
          $qualifiers['approximate']['year'] = TRUE;
          break;

        case '%':
          $qualifiers['uncertain']['year'] = TRUE;
          $qualifiers['approximate']['year'] = TRUE;
          break;
      }
    }
    if (array_key_exists(EDTFUtils::QUALIFIER_YEAR_ONLY, $parsed_date) && !empty($parsed_date[EDTFUtils::QUALIFIER_YEAR_ONLY])) {
      switch ($parsed_date[EDTFUtils::QUALIFIER_YEAR_ONLY]) {
        case '?':
          $qualifiers['uncertain']['year'] = TRUE;
          break;

        case '~':
          $qualifiers['approximate']['year'] = TRUE;
          break;

        case '%':
          $qualifiers['uncertain']['year'] = TRUE;
          $qualifiers['approximate']['year'] = TRUE;
          break;
      }
    }
    if (array_key_exists(EDTFUtils::QUALIFIER_MONTH, $parsed_date) && !empty($parsed_date[EDTFUtils::QUALIFIER_MONTH])) {
      switch ($parsed_date[EDTFUtils::QUALIFIER_MONTH]) {
        case '?':
          $qualifiers['uncertain']['year'] = TRUE;
          $qualifiers['uncertain']['month'] = TRUE;
          break;

        case '~':
          $qualifiers['approximate']['year'] = TRUE;
          $qualifiers['approximate']['month'] = TRUE;
          break;

        case '%':
          $qualifiers['uncertain']['year'] = TRUE;
          $qualifiers['uncertain']['month'] = TRUE;
          $qualifiers['approximate']['year'] = TRUE;
          $qualifiers['approximate']['month'] = TRUE;
          break;
      }
    }
    if (array_key_exists(EDTFUtils::QUALIFIER_MONTH_ONLY, $parsed_date) && !empty($parsed_date[EDTFUtils::QUALIFIER_MONTH_ONLY])) {
      switch ($parsed_date[EDTFUtils::QUALIFIER_MONTH_ONLY]) {
        case '?':
          $qualifiers['uncertain']['month'] = TRUE;
          break;

        case '~':
          $qualifiers['approximate']['month'] = TRUE;
          break;

        case '%':
          $qualifiers['uncertain']['month'] = TRUE;
          $qualifiers['approximate']['month'] = TRUE;
          break;
      }
    }
    if (array_key_exists(EDTFUtils::QUALIFIER_DAY, $parsed_date) && !empty($parsed_date[EDTFUtils::QUALIFIER_DAY])) {
      switch ($parsed_date[EDTFUtils::QUALIFIER_DAY]) {
        case '?':
          $qualifiers['uncertain']['year'] = TRUE;
          $qualifiers['uncertain']['month'] = TRUE;
          $qualifiers['uncertain']['day'] = TRUE;
          break;

        case '~':
          $qualifiers['approximate']['year'] = TRUE;
          $qualifiers['approximate']['month'] = TRUE;
          $qualifiers['approximate']['day'] = TRUE;
          break;

        case '%':
          $qualifiers['uncertain']['year'] = TRUE;
          $qualifiers['uncertain']['month'] = TRUE;
          $qualifiers['uncertain']['day'] = TRUE;
          $qualifiers['approximate']['year'] = TRUE;
          $qualifiers['approximate']['month'] = TRUE;
          $qualifiers['approximate']['day'] = TRUE;
          break;
      }
    }
    if (array_key_exists(EDTFUtils::QUALIFIER_DAY_ONLY, $parsed_date) && !empty($parsed_date[EDTFUtils::QUALIFIER_DAY_ONLY])) {
      switch ($parsed_date[EDTFUtils::QUALIFIER_DAY_ONLY]) {
        case '?':
          $qualifiers['uncertain']['day'] = TRUE;
          break;

        case '~':
          $qualifiers['approximate']['day'] = TRUE;
          break;

        case '%':
          $qualifiers['uncertain']['day'] = TRUE;
          $qualifiers['approximate']['day'] = TRUE;
          break;
      }
    }
    $qualifier_parts = [];
    $part_labels = [
      'year' => $this->t('year'),
      'month' => $this->t('month'),
      'day' => $this->t('day'),
    ];
    $qualifier_labels = [
      'uncertain' => $this->t('uncertain'),
      'approximate' => $this->t('approximate'),
    ];

    foreach ($qualifiers as $qualifier => $parts) {
      $keys = array_keys($parts);
      switch (count($keys)) {
        case 1:
        case 2:
          $translated_parts = array_map(function ($key) use ($part_labels) {
            return $part_labels[$key];
          }, $keys);
          $qualifier_parts[] = $this->t('@parts @qualifier', [
            '@parts' => implode(' ' . $this->t('and') . ' ', $translated_parts),
            '@qualifier' => $qualifier_labels[$qualifier],
          ]);
          break;

        case 3:
          $qualifier_parts[] = $qualifier_labels[$qualifier];
          break;
      }
    }
    if (count($qualifier_parts) > 0) {
      return $this->t('@date (@qualifiers)', [
        '@date' => $formatted_date,
        '@qualifiers' => implode('; ', $qualifier_parts),
      ]);
    }
    return $formatted_date;
  }

}
