<?php
declare(strict_types=1);

namespace Energietracker\Tests\Support;

use Energietracker\Support\FieldRules;
use PHPUnit\Event\Test\PreparationStarted;
use PHPUnit\Event\Test\PreparationStartedSubscriber;
use PHPUnit\Event\TestSuite\Finished;
use PHPUnit\Event\TestSuite\FinishedSubscriber;
use PHPUnit\Event\TestSuite\TestSuiteForTestClass;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;

/**
 * v3.14.0 — Jeder Test beginnt wie eine eigene Anfrage (eingetragen in phpunit.xml.dist).
 *
 * Im Betrieb beginnt jede Anfrage mit leerem Speicher. Die Testrunde läuft dagegen in einem Prozess über alle Tests,
 * und dort blieb liegen, was eine Anfrage nie überlebt. Die volle Runde stand so vor v3.14.0 bei 478 MB von 512 MB:
 * - der statische Merker {@see FieldRules::view()}: je Dateipfad eine Sicht. Jeder Test hat ein eigenes
 *   Datenverzeichnis, also kam je Test ein Satz Sichten dazu und blieb (am Ende rund 140 MB);
 * - statische Zwischenspeicher einzelner Testklassen (Beispielhaushalte, Kataloge; rund 80 MB) nach ihrer Klasse;
 * - Zyklen: ConsumptionService reicht sich an BillingPeriodService und BillService weiter, ActivityService und die
 *   Dienste, die ihr melden, kennen einander, und manche Tests geben Diensten Rückrufe auf sich selbst. So hängt nach
 *   einem Test sein ganzer Dienstgraph samt Merkern in Zyklen, und den gibt nur der Zyklensammler von PHP frei. Der
 *   lief in der Runde zu selten: Bis zu 177 MB warteten auf ihn.
 *
 * Darum vor jedem Test: die Merker der Anwendung leeren ({@see APP_RESETS}) und die Zyklen einsammeln. Nach jeder
 * Testklasse: ihre eigenen statischen Eigenschaften zurück auf den Vorgabewert. Innerhalb der Klasse bleibt ein
 * Zwischenspeicher, wofür er gedacht ist. tests/unit/Support/TestIsolationTest.php prüft die Wirkung in einem eigenen
 * PHPUnit-Lauf mit dieser Konfiguration.
 */
final class TestIsolationExtension implements Extension
{
    /**
     * Klassen der Anwendung mit statischem Merker, je mit `reset()`. TestIsolationTest gleicht die Liste mit src/ ab
     * (statische Eigenschaften, die leer beginnen) und lässt dort kein `static $x` in einer Funktion zu.
     */
    public const APP_RESETS = [FieldRules::class];

    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        $facade->registerSubscribers(
            new class implements PreparationStartedSubscriber {
                public function notify(PreparationStarted $event): void
                {
                    TestIsolationExtension::beforeTest();
                }
            },
            new class implements FinishedSubscriber {
                public function notify(Finished $event): void
                {
                    $suite = $event->testSuite();
                    if ($suite instanceof TestSuiteForTestClass) TestIsolationExtension::afterClass($suite->className());
                }
            },
        );
    }

    /** Vor jedem Test, nach dem vorigen samt tearDown: Merker leer, Zyklen des vorigen Tests freigegeben. */
    public static function beforeTest(): void
    {
        foreach (self::APP_RESETS as $class) $class::reset();
        gc_collect_cycles();
    }

    /** Nach einer Testklasse (nach tearDownAfterClass): ihre eigenen statischen Eigenschaften auf den Vorgabewert. */
    public static function afterClass(string $class): void
    {
        if (!class_exists($class, false)) return;
        foreach ((new \ReflectionClass($class))->getProperties(\ReflectionProperty::IS_STATIC) as $p) {
            if ($p->getDeclaringClass()->getName() !== $class || !$p->hasDefaultValue()) continue;
            $p->setValue(null, $p->getDefaultValue());
        }
    }
}
