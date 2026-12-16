# Testing Guide for Concurrent Resource Access Control

This document outlines the testing architecture, conventions, and workflows for **Concurrent Resource Access Control**.

---

## Test Runner Setup

We are using PHPUnit for running tests.

### Setup & Installation

Before running tests, ensure the test runner dependencies are installed:

```bash
# Install / update PHPUnit tooling
composer composer-phpunit update

# or all tools including PHP_CodeSniffer and PHPStan
composer composer-tools update
```

---

## Test Categories & Architecture

We distinguish between three primary levels of automated tests:

| Test Type               | Description                                                                                                    | Database Access          |
|:------------------------|:---------------------------------------------------------------------------------------------------------------|:-------------------------|
| **Unit Tests**          | Tests pure logic, data transformations, calculations, and domain services in complete isolation.               | No                       |
| **Headless Tests**      | Bootstraps a headless CiviCRM instance (`HeadlessInterface`) with minimal schema and services.                 | Minimal / In-memory      |
| **Transactional Tests** | Runs tests inside an isolated database transaction (`TransactionalInterface`) that rolls back after each test. | Full (isolated rollback) |

### Choosing the Right Test Type

- **Use Unit Tests** when verifying algorithms, monetary calculations, validators, formatters, and classes that
  receive dependencies via constructor injection or mocks.
- **Use Headless Tests** when testing service wiring, schema queries, or API contracts that do not alter persistent
  database state.
- **Use Transactional Tests** when testing database persistence, hooks, event listeners, APIv4 CRUD actions, or complex
  workflows involving multiple database entities.

---

## Test Bootstrap & Container Lifecycle

The test suite is bootstrapped via `tests/phpunit/bootstrap.php`.

### Classloader Setup

During bootstrap:

1. `cv` is invoked to initialize the CiviCRM classloader (`php:boot --level=classloader`).
2. Extension directories (`CRM/` and `Civi/`) and dependent extensions defined in `info.xml` are dynamically registered
   with the `ClassLoader`.
3. If present, `tests/phpunit/bootstrap.local.php` is loaded to allow environment-specific overrides.

### Dependency Injection Container Customization

For integration tests requiring mocked or substituted services in the CiviCRM dependency injection (DI) container,
you can define or update the container hook function in `tests/phpunit/bootstrap.php`:

```php
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

/**
 * Modify DI container for tests.
 */
function _crac_test_civicrm_container(ContainerBuilder $container): void {
  // Example: override a service with a test double or mock definition
  // $container->setDefinition('crac.my_service', new Definition(TestServiceDouble::class));
}
```

### Organizing Test Doubles and Mocks

Place reusable test doubles, stubs, and mocks under `tests/phpunit/Civi/Crac/Mock/`. Ensure mock
states and static registries are explicitly reset in `tearDown()` to avoid issues across test runs.

---

## Writing Tests: Patterns & Conventions

All test files must reside in `tests/phpunit/` (mirroring the namespace/directory structure of the code under test),
include strict types (`declare(strict_types = 1);`), and adhere to PSR-12 coding standards.

### Assertions & Best Practices

1. **Use Static Assertions**:
   Always invoke PHPUnit assertions via `static::assert*()` (e.g. `static::assertSame()`, `static::assertTrue()`,
   `static::assertCount()`) rather than `$this->assert*()`.

2. **Floating-Point & Monetary Comparisons**:
   When testing financial calculations, currency amounts, percentages, or tax rates, avoid exact equality assertions
   (`assertSame`) due to potential floating-point inaccuracies. Instead, assert within an acceptable precision
   delta:
   ```php
   // Compare monetary calculations with a precision delta of 0.001
   static::assertEqualsWithDelta(120.50, $calculatedTotal, 0.001);

   // Compare tax rates or percentages with a precision delta of 0.0001
   static::assertEqualsWithDelta(0.19, $calculatedTaxRate, 0.0001);
   ```

3. **Partial Array Matching for API Responses**:
   Avoid asserting the entire array result of APIv4 or core queries if unasserted default columns or timestamps may
   change across CiviCRM versions. Assert specific required keys or use subset matching:
   ```php
   static::assertSame('Completed', $result['status_id:name']);
   static::assertSame(100.0, (float) $result['total_amount']);
   ```

4. **PHPStan-Safe Type Casting**:
   When reading values from APIv4 result objects or database arrays, cast IDs and numerical fields explicitly (e.g.,
   `(int) $result['id']`) or use type-safe extraction helpers to keep test code clean and static-analysis compliant.

---

### Unit Test Example

```php
<?php
declare(strict_types = 1);

namespace CRM_Crac;

use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass \CRM_Crac_Calculator
 * @group unit
 */
final class CalculatorTest extends TestCase {

  /**
   * @covers ::calculateDiscount
   */
  public function testCalculateDiscountAppliesCorrectRate(): void {
    $calculator = new \CRM_Crac_Calculator();
    $result = $calculator->calculateDiscount(100.0, 0.20);

    static::assertEqualsWithDelta(80.0, $result, 0.001);
  }

}
```

### Headless Integration Test Example

Implement `\Civi\Test\HeadlessInterface` to initialize a minimal headless CiviCRM test environment:

```php
<?php
declare(strict_types = 1);

namespace CRM_Crac;

use Civi\Test\HeadlessInterface;
use Civi\Test\HookInterface;
use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass \Civi\Crac\Service\ValidationService
 * @group headless
 */
final class ValidationServiceTest extends TestCase implements HeadlessInterface, HookInterface {

  public function setUpHeadless(): \Civi\Test\CiviEnvBuilder {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  /**
   * @covers ::validateConfig
   */
  public function testServiceConfigurationIsValid(): void {
    $service = \Civi::service('crac_validator');
    static::assertTrue($service->validateConfig(['enabled' => TRUE]));
  }

}
```

### Transactional Database Test Example

Implement both `\Civi\Test\HeadlessInterface` and `\Civi\Test\TransactionalInterface`. All database changes made during
the test will automatically be rolled back on teardown.

```php
<?php
declare(strict_types = 1);

namespace CRM_Crac;

use Civi\Api4\Contact;
use Civi\Api4\Contribution;
use Civi\Test\HeadlessInterface;
use Civi\Test\HookInterface;
use Civi\Test\TransactionalInterface;
use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass \CRM_Crac_BAO_Processor
 * @group integration
 */
final class ProcessorTest extends TestCase implements HeadlessInterface, HookInterface, TransactionalInterface {

  public function setUpHeadless(): \Civi\Test\CiviEnvBuilder {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  /**
   * @covers ::processContribution
   */
  public function testProcessContributionCreatesActivity(): void {
    // 1. Create fixture data using APIv4
    $contact = Contact::create(FALSE)
      ->addValue('contact_type', 'Individual')
      ->addValue('first_name', 'Jane')
      ->addValue('last_name', 'Doe')
      ->execute()
      ->first();

    $contribution = Contribution::create(FALSE)
      ->addValue('contact_id', (int) $contact['id'])
      ->addValue('total_amount', 50.00)
      ->addValue('financial_type_id:name', 'Donation')
      ->execute()
      ->first();

    // 2. Execute subject under test
    $processor = new \CRM_Crac_BAO_Processor();
    $result = $processor->processContribution((int) $contribution['id']);

    // 3. Assert outcome
    static::assertTrue($result);
  }

}
```

### Testing Hooks and Event Listeners

Use `HookInterface` to attach ad-hoc hook listeners for a specific test scenario:

```php
<?php
declare(strict_types = 1);

namespace CRM_Crac;

use Civi\Api4\Contact;
use Civi\Test\HeadlessInterface;
use Civi\Test\HookInterface;
use Civi\Test\TransactionalInterface;
use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass \CRM_Crac_HookListener
 * @group integration
 */
final class HookListenerTest extends TestCase implements HeadlessInterface, HookInterface, TransactionalInterface {

  public function setUpHeadless(): \Civi\Test\CiviEnvBuilder {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  /**
   * Test custom hook execution.
   */
  public function testCustomHookIsInvoked(): void {
    $hookInvoked = FALSE;

    $this->addHook('civicrm_post', function ($op, $objectName, $objectId) use (&$hookInvoked) {
      if ($objectName === 'Individual' && $op === 'create') {
        $hookInvoked = TRUE;
      }
    });

    Contact::create(FALSE)
      ->addValue('contact_type', 'Individual')
      ->addValue('last_name', 'Tester')
      ->execute();

    static::assertTrue($hookInvoked, 'Expected civicrm_post hook to be triggered on contact creation.');
  }

}
```

---

## Fixtures & Test Data Generation

Creating consistent, valid test data is essential for reliable transactional tests. Several fixture patterns can be
adopted depending on test suite scale.

### Local Helper Methods

Private methods inside the test class (e.g. `createContact()`) are a simple solution:

```php
private function createIndividualContact(string $firstName = 'John', string $lastName = 'Doe'): int {
  $contact = \Civi\Api4\Contact::create(FALSE)
    ->addValue('contact_type', 'Individual')
    ->addValue('first_name', $firstName)
    ->addValue('last_name', $lastName)
    ->execute()
    ->first();

  return (int) $contact['id'];
}
```

### Test Fixtures

Fixture classes in `tests/phpunit/.../Fixtures/` are reusable and can have additional type hints.:

```php
namespace Civi\Crac\Fixtures;

use Civi\Api4\Contact;

final class ContactFixture {

  /**
   * @phpstan-return array{id: int, display_name: string}
   */
  public static function createIndividual(array $overrides = []): array {
    $values = array_merge([
      'contact_type' => 'Individual',
      'first_name' => 'Alice',
      'last_name' => 'Smith',
    ], $overrides);

    $contact = Contact::create(FALSE)
      ->setValues($values)
      ->execute()
      ->first();

    return [
      'id' => (int) $contact['id'],
      'display_name' => (string) $contact['display_name'],
    ];
  }

}
```

### Use and/or extend `systopia/civicrm-test-fixtures` as an external dev dependency

A standardized library for creating core CiviCRM entities and multi-entity scenarios:

- **Builders** (e.g. `ContactBuilder`): Create single entities with sensible defaults and return the generated `int` ID.
- **Scenarios** (e.g. `ContributionScenario`): Build interconnected entity graphs (e.g. Contact + Membership +
  Contribution).
- **Fixture Bags** (e.g. `ContributionBag`): Provide immutable value objects with validated schemas to access entity IDs
  and data safely.

```php
use Systopia\TestFixtures\Fixtures\Scenarios\ContributionScenario;

$bag = ContributionScenario::contactWithMembershipAndPendingContribution(
  contactOverrides: ['first_name' => 'Ada', 'last_name' => 'Lovelace'],
  contributionOverrides: ['total_amount' => 100.00, 'currency' => 'EUR'],
);

$data = $bag->toArray();
$contactId = $data['contactId'];
$contributionId = $data['contributionId'];
```

---

## Simulating Logged-In User & Request Context

For API or controller actions that depend on the active session contact, simulate the logged-in user:

```php
protected function setLoggedInContact(int $contactId): void {
  \CRM_Core_Session::singleton()->set('userID', $contactId);
}

protected function resetLoggedInContact(): void {
  \CRM_Core_Session::singleton()->set('userID', NULL);
}
```

---

## Time & Clock Freezing

For tests that calculate deadlines, grace periods, or scheduled dates, avoid `time()` or `new DateTime()`
non-determinism by freezing time:

- Use [Symfony PHPUnit Bridge ClockMock](https://symfony.com/doc/current/components/phpunit_bridge.html#clock-mocking)
  (`ClockMock::withClockMock(TRUE)` / `ClockMock::withClockMock(FALSE)`).
- When using system clock wrappers, inject a fixed `\DateTimeImmutable` or set `putenv('TIME_FUNC=frozen')` in
  `setUpBeforeClass()` / `tearDownAfterClass()`.

---

## Deprecation Management

We strictly monitor deprecations to ensure compatibility across supported CiviCRM releases and PHP versions without
unexpected CI breaks.

### Deprecation Policy & Baseline

`phpunit.xml.dist` configures Symfony PHPUnit Bridge:

```xml
<env name="SYMFONY_DEPRECATIONS_HELPER" value="max[direct]=0&amp;baselineFile=./tests/ignored-deprecations.json"/>
```

- Direct deprecations triggered directly by the extension's code must remain at `0`.
- Known or upstream deprecations from CiviCRM core or third-party packages are cataloged in
  `tests/ignored-deprecations.json`.

### Updating the Deprecation Baseline

If an upstream update or dependency introduces deprecations that cannot immediately be resolved in the extension:

1. **Regenerate the baseline**:
   ```bash
   SYMFONY_DEPRECATIONS_HELPER="generateBaseline=true&baselineFile=./tests/ignored-deprecations.json" composer phpunit
   ```
2. **Review the diff** in `tests/ignored-deprecations.json` to verify that only expected upstream deprecations are
   ignored.
3. Commit the updated `tests/ignored-deprecations.json` file.

---

## Running Tests Locally

All tests can be executed via Composer commands:

```bash
# Run the entire test suite with coverage summary
composer phpunit

# Run a specific test file
composer phpunit -- tests/phpunit/CRM/Crac/CalculatorTest.php

# Filter tests by method or class name
composer phpunit -- --filter testCalculateDiscountAppliesCorrectRate

# Run a specific test group
composer phpunit -- --group unit
composer phpunit -- --group headless
composer phpunit -- --group integration

# Generate HTML code coverage report
composer phpunit -- --coverage-html coverage/
```

Alternatively, invoke `simple-phpunit` directly:

```bash
./tools/phpunit/vendor/bin/simple-phpunit
./tools/phpunit/vendor/bin/simple-phpunit --filter testCalculateDiscountAppliesCorrectRate
```

---

## Continuous Integration (CI)

Automated tests run on every pull request and push to `main` via GitHub Actions (`.github/workflows/phpunit.yml`):

- Executes against a matrix of PHP versions (PHP 8.1, 8.5, and/or 8.6).
- Tests both `--prefer-stable` and `--prefer-lowest` dependency constraints against `civicrm-standalone`.
- Asserts strict type checks, deprecation budgets, and test pass rates.
