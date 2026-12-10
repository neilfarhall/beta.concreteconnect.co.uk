<?php

namespace Drupal\Tests\realname\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

// cspell:ignore endverbatim
/**
 * Tests Twig processing of the real name pattern.
 */
#[Group('Realname')]
#[RunTestsInSeparateProcesses]
class RealnameTwigPatternTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field',
    'realname',
    'realname_test',
    'system',
    'token',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installSchema('realname', ['realname']);
    $this->installConfig(['realname', 'system']);

    foreach (['field_first_name', 'field_preferred_name', 'field_last_name'] as $field_name) {
      FieldStorageConfig::create([
        'field_name' => $field_name,
        'entity_type' => 'user',
        'type' => 'string',
      ])->save();
      FieldConfig::create([
        'field_name' => $field_name,
        'entity_type' => 'user',
        'bundle' => 'user',
      ])->save();
    }
  }

  /**
   * Tests that Twig in an administrator-defined pattern keeps working.
   */
  #[DataProvider('providerPatternTwigIsProcessed')]
  public function testPatternTwigIsProcessed(string $pattern, array $values, string $expected): void {
    $this->assertSame($expected, $this->generateRealname($pattern, $values));
  }

  /**
   * Data provider for testPatternTwigIsProcessed().
   */
  public static function providerPatternTwigIsProcessed(): array {
    return [
      'plain tokens' => [
        '[user:field_first_name] [user:field_last_name]',
        ['field_first_name' => 'Ada', 'field_last_name' => 'Lovelace'],
        'Ada Lovelace',
      ],
      'empty token collapses spaces' => [
        '[user:field_first_name] [user:field_preferred_name] [user:field_last_name]',
        ['field_first_name' => 'Ada', 'field_last_name' => 'Lovelace'],
        'Ada Lovelace',
      ],
      // The pattern from https://www.drupal.org/i/3207285.
      'conditional, empty' => [
        "{{ '[user:field_first_name]' }} {% if '[user:field_preferred_name]' %}([user:field_preferred_name]) {% endif %}[user:field_last_name]",
        ['field_first_name' => 'Ada', 'field_last_name' => 'Lovelace'],
        'Ada Lovelace',
      ],
      'conditional, filled' => [
        "{{ '[user:field_first_name]' }} {% if '[user:field_preferred_name]' %}([user:field_preferred_name]) {% endif %}[user:field_last_name]",
        ['field_first_name' => 'Ada', 'field_preferred_name' => 'Countess', 'field_last_name' => 'Lovelace'],
        'Ada (Countess) Lovelace',
      ],
      'conditional, double quoted' => [
        '{% if "[user:field_preferred_name]" %}[user:field_preferred_name]{% else %}[user:field_first_name]{% endif %}',
        ['field_first_name' => 'Ada', 'field_preferred_name' => 'Countess'],
        'Countess',
      ],
      'token inside a longer string' => [
        "{{ 'Dr. [user:field_last_name]' }}",
        ['field_last_name' => 'Lovelace'],
        'Dr. Lovelace',
      ],
      'filter applied to a token' => [
        "{{ '[user:field_last_name]'|upper }}",
        ['field_last_name' => 'Lovelace'],
        'LOVELACE',
      ],
      'filter applied to a longer string' => [
        "{{ 'Dr. [user:field_last_name]'|upper }}",
        ['field_last_name' => 'Lovelace'],
        'DR. LOVELACE',
      ],
      'comparison' => [
        "{% if '[user:field_first_name]' == 'Ada' %}Countess{% endif %}",
        ['field_first_name' => 'Ada'],
        'Countess',
      ],
      'escaped quote in a string' => [
        "{{ 'it\\'s [user:field_first_name]' }}",
        ['field_first_name' => 'Ada'],
        "it's Ada",
      ],
      'interpolation' => [
        '{{ "Dr. #{ \'[user:field_last_name]\' }" }}',
        ['field_last_name' => 'Lovelace'],
        'Dr. Lovelace',
      ],
      'whitespace control' => [
        "[user:field_first_name] {{- ' [user:field_last_name]' -}}",
        ['field_first_name' => 'Ada', 'field_last_name' => 'Lovelace'],
        'Ada Lovelace',
      ],
      'token inside a comment' => [
        '{# [user:field_first_name] #}[user:field_last_name]',
        ['field_first_name' => 'Ada', 'field_last_name' => 'Lovelace'],
        'Lovelace',
      ],
      'pattern arithmetic' => [
        '{{ 1 + 1 }} [user:field_first_name]',
        ['field_first_name' => 'Ada'],
        '2 Ada',
      ],
      'hash literal' => [
        "{{ {'a': '[user:field_first_name]'}.a }}",
        ['field_first_name' => 'Ada'],
        'Ada',
      ],
      // Proves the function is available, so the payload below is meaningful.
      'Twig function' => [
        "{{ entity_load('user', 1).mail.value }}",
        [],
        'victim@example.com',
      ],
      'ampersand' => [
        '[user:field_first_name]',
        ['field_first_name' => 'Ada & Byron'],
        'Ada & Byron',
      ],
    ];
  }

  /**
   * Tests that Twig in user-supplied field values is never evaluated.
   */
  #[DataProvider('providerFieldValueTwigIsNotProcessed')]
  public function testFieldValueTwigIsNotProcessed(string $pattern, string $field_name, string $expected, string $payload): void {
    $values = ['field_first_name' => 'Ada', 'field_last_name' => 'Lovelace', 'mail' => 'ada@example.com'];
    $values[$field_name] = $payload;
    $this->assertSame(sprintf($expected, $payload), $this->generateRealname($pattern, $values));
  }

  /**
   * Data provider for testFieldValueTwigIsNotProcessed().
   *
   * Places each payload in each Twig context a token can appear in.
   */
  public static function providerFieldValueTwigIsNotProcessed(): \Generator {
    $payloads = [
      '{{ 7*7 }}',
      '7*7',
      '{% if true %}49{% endif %}',
      '{{ 7*7',
      '{% endverbatim %}{{ 7*7 }}',
      "x' ~ (7*7) ~ '",
      'x" ~ (7*7) ~ "',
      '#{7*7}',
      "O'Brien",
      'back\\slash',
      '[user:mail]',
      "{{ entity_load('user', 1).mail.value }}",
      // Field tokens encode quotes, so a real attack avoids them.
      '{% set t %}user{% endset %}{{ entity_load(t, 1).mail.value }}',
    ];
    $contexts = [
      'text' => [
        '[user:field_first_name] [user:field_last_name]',
        'field_first_name',
        '%s Lovelace',
      ],
      'single quoted' => [
        "{{ '[user:field_first_name]' }} {% if '[user:field_preferred_name]' %}([user:field_preferred_name]) {% endif %}[user:field_last_name]",
        'field_preferred_name',
        'Ada (%s) Lovelace',
      ],
      'double quoted' => [
        '{{ "[user:field_first_name]" }} [user:field_last_name]',
        'field_first_name',
        '%s Lovelace',
      ],
      'longer string' => [
        "{{ 'Dr. [user:field_last_name]' }}",
        'field_last_name',
        'Dr. %s',
      ],
      'interpolation' => [
        '{{ "Dr. #{ \'[user:field_last_name]\' }" }}',
        'field_last_name',
        'Dr. %s',
      ],
      'expression' => [
        '{{ [user:field_last_name] }}',
        'field_last_name',
        '%s',
      ],
      // Markup is not escaped, so a quote in the payload can end the string.
      'single quoted, raw token' => [
        "{{ '[user:realname-test-raw]' }}",
        'field_first_name',
        '%s',
      ],
      'double quoted, raw token' => [
        '{{ "[user:realname-test-raw]" }}',
        'field_first_name',
        '%s',
      ],
    ];
    foreach ($contexts as $context => $case) {
      foreach ($payloads as $payload) {
        yield "$context: $payload" => [...$case, $payload];
      }
    }
  }

  /**
   * Tests that a Twig runtime error falls back to the account name.
   */
  public function testTwigRuntimeErrorFallsBackToAccountName(): void {
    $this->config('realname.settings')->set('pattern', '{{ [user:field_first_name] + 1 }}')->save();
    $account = User::create(['name' => 'ada', 'field_first_name' => 'not a number']);
    $account->save();
    $this->assertSame('ada', realname_update($account));
  }

  /**
   * Tests that the update removes real names stored by vulnerable releases.
   */
  public function testUpdateRemovesStoredRealnames(): void {
    $this->config('realname.settings')->set('pattern', '[user:field_first_name]')->save();
    $account = User::create(['name' => 'ada', 'field_first_name' => '{{ 7*7 }}']);
    $account->save();
    \Drupal::database()->merge('realname')->keys(['uid' => $account->id()])->fields(['realname' => '49', 'created' => 0])->execute();
    $this->assertSame('49', realname_load($account));

    \Drupal::moduleHandler()->loadInclude('realname', 'install');
    realname_update_10001();

    $this->assertSame('{{ 7*7 }}', realname_load($account));
  }

  /**
   * Generates a real name for a new user.
   *
   * @param string $pattern
   *   The real name pattern.
   * @param array $values
   *   User entity values.
   *
   * @return string
   *   The generated real name.
   */
  protected function generateRealname(string $pattern, array $values): string {
    $this->config('realname.settings')->set('pattern', $pattern)->save();
    // A user whose data a Twig payload could read. Its real name is stored
    // up front so that loading it does not generate it again, recursively.
    $victim = User::create(['name' => 'victim', 'mail' => 'victim@example.com']);
    $victim->save();
    \Drupal::database()->insert('realname')->fields(['uid' => $victim->id(), 'realname' => 'Victim', 'created' => 0])->execute();
    $account = User::create($values + ['name' => $this->randomMachineName()]);
    $account->save();
    return realname_update($account);
  }

}
