<?php

const RFQ_OPTIONAL_FEATURES = [
  'air_pump_150w' => '150 watt air pump',
  'exhaust_fan_550w' => '550 watt exhaust fan',
];

function rfq_from_lines(array $rfq): array {
  $name = trim((string)($rfq['requester_contact_name'] ?? ''));
  if ($name === '') {
    $name = trim((string)($rfq['requested_by_username'] ?? ''));
  }
  $values = [
    'Company:' => trim((string)($rfq['requester_company_name'] ?? '')),
    'Contact:' => $name,
    'Email:' => trim((string)($rfq['requester_email'] ?? '')),
    'Phone:' => trim((string)($rfq['requester_phone'] ?? '')),
  ];
  $lines = [];
  foreach ($values as $label => $value) {
    if ($value !== '') {
      $lines[] = sprintf('%-18s%s', $label, $value);
    }
  }
  return $lines;
}

function rfq_split_optional_features(string $features): array {
  $selected = array_fill_keys(array_keys(RFQ_OPTIONAL_FEATURES), '');
  $remaining = [];
  foreach (preg_split('/\R/', $features) as $line) {
    $key = array_search($line, RFQ_OPTIONAL_FEATURES, true);
    if ($key !== false) {
      $selected[$key] = '1';
    } else {
      $remaining[] = $line;
    }
  }
  return [implode("\n", $remaining), $selected];
}

function rfq_join_optional_features(string $features, array $fields): string {
  [$features] = rfq_split_optional_features($features);
  $lines = [];
  if (trim($features) !== '') {
    $lines[] = rtrim($features);
  }
  foreach (RFQ_OPTIONAL_FEATURES as $field => $label) {
    if (($fields[$field] ?? '') === '1') {
      $lines[] = $label;
    }
  }
  return implode("\n", $lines);
}
