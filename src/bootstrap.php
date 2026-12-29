<?php
declare(strict_types=1);

namespace Energietracker;

use Energietracker\Http\CrossSiteGuard;
use Energietracker\Http\ErrorHandler;
use Energietracker\Http\HostList;
use Energietracker\Http\HttpStatusException;
use Energietracker\Http\Request;
use Energietracker\Http\Response;
use Energietracker\Http\Router;
use Energietracker\Logging\Logger;
use Energietracker\Storage\JsonStore;
use Energietracker\Storage\Migrator;
use Energietracker\Storage\WriteLock;
use Energietracker\Config\Countries;
use Energietracker\Services\{
    MeterService, ReadingService, ContractService, ConsumptionService,
    TemperatureService, RegressionService, ForecastService, AnomalyService,
    WeatherService, BackupService, SettingsService, DiagnosticsService,
    ReadingImportService, CsvExportService,
    DeliveryService, DeliveryConsumptionService, BenchmarkService, ConversionFactorService,
    TariffComparisonService, TariffSwitchService,
    RecommendationService, ReminderService, PdfReportService,
    StromSaldoService, PvSummaryService, HealthCheckService, DemoService,
    AuthService, IngestService, I18nService, ClimateNormalService,
    AgendaService, CalendarService, SummaryService, InstanceService,
    AttachmentService, OcrService, PeriodService, TenancyService, TenancyBudgetService,
    Co2CostService, Co2SplitService, BillService, MarketPriceService, EvChargingReportService, HeatPumpService,
    SeriesImportService, ReferenceService, EvccService, IntervalService, FlexibilityService,
    DocsService, ReportModelService, ReportAdviceService, ActivityService, BillExpectedService,
    BillingPeriodService
};
use Energietracker\Controllers\{
    MeterController, ReadingController, ContractController,
    ConsumptionController, ForecastController, TemperatureController,
    SettingsController, BackupController, DiagnosticsController, UtilitiesController,
    ExportController,
    DeliveryController, BenchmarkController, TariffComparisonController,
    TariffSwitchController,
    RecommendationController, ReminderController, ReportController,
    StromSaldoController, PvSummaryController, HealthController, DemoController,
    AuthController, IngestController, SessionController, ManifestController, AgendaController,
    AttachmentController, PeriodController, TenancyController, Co2Controller, BillController, MarketPriceController, EvChargingController, HeatPumpController,
    SeriesImportController, EvccController, FlexibilityController, DocsController, ActivityController
};
use Energietracker\Services\EnergyFlowDayService;        // v3.5.0 (F1027)
use Energietracker\Controllers\EnergyFlowController;     // v3.5.0 (F1027)
use Energietracker\Controllers\UpdateCheckController;    // v3.6.0
use Energietracker\Services\ScenarioService;             // v3.6.0 (F1031)
use Energietracker\Controllers\ScenarioController;       // v3.6.0 (F1031)
use Energietracker\Services\FlexibilityInsightService;   // v3.6.0 — Flexibilität: Ampel, Hebel, Zeitfenster
use Energietracker\Services\InboxService;                // v3.7.0 — Posteingang für Versorgerpost
use Energietracker\Services\Inbox\{ProviderRegistry, LocalProvider, Proposals as InboxProposals, Applier as InboxApplier};
use Energietracker\Controllers\InboxController;          // v3.7.0
use Energietracker\Services\RightsService;               // v3.11.0 (F1035) — Rechte als Kunde
use Energietracker\Controllers\RightsController;         // v3.11.0 (F1035)

/**
 * Minimal hand-rolled autoloader for the Energietracker namespace.
 * No Composer required — keeps deployment a single-file copy.
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'Energietracker\\';
    if (!str_starts_with($class, $prefix)) return;
    $relative = substr($class, strlen($prefix));
    $path = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($path)) require_once $path;
});

final class App
{
    public Router $router;
    public Logger $logger;
    public JsonStore $store;
    /** v3.14.0 (N1006, Paket B1) — Ergebnisse über Anfragen (data/cache/), null bei ET_CACHE=off */
    public ?\Energietracker\Storage\ResultCache $results = null;
    public SettingsService $settings;
    public MeterService $meters;
    public ReadingService $readings;
    public ContractService $contracts;
    public ConsumptionService $consumption;
    public TemperatureService $temperatures;
    public WeatherService $weather;
    public ClimateNormalService $climate;   // v2.8.0
    public RegressionService $regression;
    public ForecastService $forecasts;
    public AnomalyService $anomalies;
    public BackupService $backups;
    public DiagnosticsService $diagnostics;
    public ReadingImportService $readingImport;
    public CsvExportService $csvExport;
    public DeliveryService $deliveries;
    public DeliveryConsumptionService $deliveryConsumption;
    public ConversionFactorService $factors;   // v2.5.0 — F1012
    public BenchmarkService $benchmark;
    public TariffComparisonService $tariffs;
    public TariffSwitchService $tariffSwitch;
    public \Energietracker\Services\DynamicTariffService $dynamicTariff;   // v3.15.0 (B4, E56)
    public \Energietracker\Services\Inbox\FolderIntake $inboxFolder;   // v3.7.0 (Paket betrieb) — überwachter Ordner
    public \Energietracker\Services\DossierService $dossier;           // v3.7.0 (Paket betrieb) — Akte je Zähler und Vertrag
    public \Energietracker\Services\DocumentArchive $documents;       // v3.15.0 (#124) — alle Dokumente
    public RecommendationService $recommendations;
    public ReminderService $reminders;
    public PdfReportService $reports;
    public StromSaldoService $stromSaldo;
    public PvSummaryService $pvSummary;
    public HealthCheckService $health;
    public DemoService $demo;
    public AuthService $auth;
    public \Energietracker\Services\HomeAssistant\ReadMarker $haReads;   // v3.14.0 — zuletzt von Home Assistant gelesen
    public \Energietracker\Services\PeopleService $people;   // v3.6.0 — Personenverzeichnis
    public IngestService $ingest;
    public I18nService $i18n;
    public InstanceService $instance;   // v3.1.0
    public \Energietracker\Services\HomeAssistantNotifyService $haNotify;   // v3.9.0 (F1033) — Benachrichtigungen an Home Assistant
    public AgendaService $agenda;       // v3.1.0 (H1, B5)
    public CalendarService $calendar;   // v3.1.0 (H1, MKT-09)
    public SummaryService $summary;     // v3.1.0 (H1, API-33)
    public AttachmentService $attachments;   // v3.1.0 (H2, B1)
    public OcrService $ocr;                  // v3.1.0 (H2, MKT-08)
    public PeriodService $periods;           // v3.1.0 (H3, B2)
    public TenancyService $tenancies;        // v3.1.0 (H3, F1008)
    public TenancyBudgetService $tenancyBudget;
    public Co2CostService $co2Costs;         // v3.1.0 (H4, CALC-27)
    public Co2SplitService $co2Split;        // v3.1.0 (H4, MKT-15)
    public BillService $bills;               // v3.1.0 (H5, B3/UI-35)
    public \Energietracker\Services\FeedInPayoutService $feedInPayouts;   // v3.13.0 (Paket vertrag)
    public MarketPriceService $marketPrices; // v3.1.0 (H6, B7/MKT-12)
    public EvChargingReportService $evCharging; // v3.1.0 (H6, MKT-14)
    public HeatPumpService $heatPumps;      // v3.1.0 (H7, MKT-18)
    public SeriesImportService $seriesImport; // v3.1.0 (H8, MKT-19)
    public ReferenceService $references;    // v3.1.0 (H8, MKT-11)
    public EvccService $evcc;               // v3.2.0 (F1022)
    public IntervalService $intervals;      // v3.3.0 (F1021)
    public FlexibilityService $flexibility; // v3.3.0 (F1021)
    public \Energietracker\Services\Para14aService $para14a;   // v3.15.0 (B3, E54) — § 14a: Modul 1 oder 2?
    public \Energietracker\Services\WorkshopPara14a $workshopPara14a;   // v3.15.0 (W4) — § 14a in der Werkstatt, Schätzung der Wärmepumpe
    public FlexibilityInsightService $flexInsights; // v3.6.0 — Ampel, Hebel, Zeitfenster
    public EnergyFlowDayService $energyFlowDay; // v3.5.0 (F1027)
    public ReportModelService $reportModel; // v3.4.0 (F1025)
    public ActivityService $activity;       // v3.4.0 (F1024)
    public BillExpectedService $billsExpected; // v3.5.0 (F1029)
    public BillingPeriodService $billingPeriods; // v3.6.0 (F1030)
    public \Energietracker\Services\ReadingCheckService $readingChecks;   // v3.9.0 (ablesung-pruefen) — Zwischenablesung prüfen
    public \Energietracker\Services\StandingReadingService $standingReadings;   // v3.14.0 (#69, E11) — stehende Stände entfernen
    public \Energietracker\Services\HouseholdImportService $householdImport;   // v3.14.0 (Paket B3) — Umzug aus einer anderen App
    public \Energietracker\Services\HouseholdService $household;   // v3.14.0 (Onboarding O1) — Haushalt einrichten, neu anfangen
    public ScenarioService $scenarios;           // v3.6.0 (F1031) — Prognose-Werkstatt
    public \Energietracker\Services\ScenarioHousehold $scenarioHousehold;   // v3.15.0 (W1) — Werkstatt: Haushaltsrechnung
    public \Energietracker\Services\ScenarioStages $scenarioStages;   // v3.15.0 (K1) — Werkstatt in drei Stufen
    public \Energietracker\Services\ScenarioUncertainty $scenarioUncertainty;   // v3.15.0 (K4) — Werkstatt: Wie sicher ist das?
    public \Energietracker\Services\MeteringConceptService $meteringConcepts;   // v3.9.0 (F1032) — Assistent „Messkonzept“
    public \Energietracker\Services\InboxDraftService $inboxDraft;   // v3.7.0 — Haushalt aus Dokumenten
    public \Energietracker\Services\ResponsibilityService $responsibility;   // v3.7.0 — Zuständig an Zählern und Verträgen
    public InboxService $inbox;                  // v3.7.0 — Posteingang
    public RightsService $rights;                // v3.11.0 (F1035) — Rechte als Kunde: Prüfungen und Befunde
    public \Energietracker\Services\LetterService $letters;   // v3.11.0 (F1036) — Briefe aus Befunden
    public ProviderRegistry $inboxProviders;     // v3.7.0 — Anbieter fürs Auslesen (lokal; Cloud meldet sich an)
    // ── v3.7.0 (Paket cloud) — Auslesen in der Cloud, Opt-in ──
    public \Energietracker\Services\Inbox\CloudConfig $inboxCloud;
    public \Energietracker\Services\Inbox\AnthropicProvider $inboxAnthropic;
    public \Energietracker\Services\Inbox\OpenAiCompatibleProvider $inboxOpenAi;

    public function __construct(string $dataDir)
    {
        // N1010: strukturierter Logger. Default-Datei-Ziel liegt unter dem
        // Datenverzeichnis, greift aber nur bei ET_LOG_DEST=file; Default
        // ist stderr (Docker-idiomatisch).
        $this->logger = new Logger(file: rtrim($dataDir, '/') . '/logs/app.log');
        ErrorHandler::install($this->logger);
        date_default_timezone_set('Europe/Berlin');

        $this->store        = new JsonStore($dataDir);
        // v3.14.0 (Paket B1, Bau-7) — die Speicherspitze jeder Anfrage, auch nach einem Abbruch am Speicher; nicht auf der
        // Kommandozeile (Tests, Werkzeuge). Früh, damit auch ein Abbruch beim Start zählt; die Arbeit nach der Antwort
        // (afterResponse: Posteingang, Benachrichtigungen) kommt danach und zählt nicht mit
        if (PHP_SAPI !== 'cli') {
            $peakDir = $this->store->rootDir();
            register_shutdown_function(static fn() => \Energietracker\Storage\MemoryPeak::record($peakDir));
        }
        // v3.14.0 (N1006, Paket B1) — vor dem ersten Lesen: Die Signatur der Daten entsteht beim Anlegen
        $this->results      = \Energietracker\Storage\ResultCache::off() ? null : new \Energietracker\Storage\ResultCache($this->store, dirname(__DIR__));
        $this->settings     = new SettingsService($this->store);
        // v3.10.0 (#36) — HTTPS ins Heimnetz: eigenes Stammzertifikat (Datei ET_CA_FILE und
        // Einstellung home_ca_pem, zusätzlich zu den Systemzertifikaten) und „nicht prüfen“ nur im Heimnetz
        \Energietracker\Support\HomeTls::configure(fn(): array => [
            'pem'      => (string)$this->settings->get('home_ca_pem', ''),
            'insecure' => (bool)$this->settings->get('home_tls_insecure', false),
        ], getenv('ET_CA_FILE') ?: null);
        // v2.7.0 — Zeitzone aus dem Länderprofil („heute" für Ablesungen,
        // Fälligkeiten, Open-Meteo). Ein unlesbarer Wert lässt Berlin stehen.
        $tz = (string)$this->settings->get('timezone', 'Europe/Berlin');
        if ($tz !== 'Europe/Berlin' && in_array($tz, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true)) {
            date_default_timezone_set($tz);
        }
        // N1007 (v2.0.0) — Lokalisierung: liest die JSON-Kataloge aus
        // public/locales/ (Single source mit dem Frontend).
        $this->i18n         = new I18nService(dirname(__DIR__) . '/public/locales', $this->settings);
        // v2.5.0 — F1012: Settings validiert die Faktorliste beim Speichern
        // und braucht dafür lokalisierte Meldungen; der Zirkel I18n → Settings
        // wird durch nachträgliches Anhängen aufgelöst.
        $this->settings->attachI18n($this->i18n);
        // v2.6.0 — stabile Fehlercodes und übersetzte generische Fehlermeldung
        Response::setErrorCodeResolver(fn(string $message): ?string => $this->i18n->errorCodeFor($message));
        // v3.15.0 — mit Rückfall ohne Daten: Die Übersetzung liest Einstellungen, die an einer beschädigten Datei scheitern können
        ErrorHandler::attachTranslator(fn(string $key, array $params): string => $this->i18n->t($key, $params),
            fn(string $key, array $params): string => $this->i18n->catalogText($key, $params));
        $this->meters       = new MeterService($this->store, $this->i18n);
        $this->meters->attachCreateRule(fn(): bool => $this->role !== 'member');   // v3.15.1 — wie adminOnly() für `POST …/meters`
        $this->readings     = new ReadingService($this->store, $this->meters, $this->i18n);
        $this->contracts    = new ContractService($this->store, $this->meters, $this->i18n);
        $this->regression   = new RegressionService();
        // v2.8.0 — Klimanormal (CALC-30): vom Temperatur-Sync geholt, von
        // Prognose, Wetterbereinigung, Saldo und (v2.10.0) Tankbuch gelesen.
        $this->climate      = new ClimateNormalService($this->store, $this->settings);
        $this->deliveryConsumption = new DeliveryConsumptionService($this->store, $this->settings, $this->climate);
        // v2.5.0 — F1012: datierte Gas-Umrechnungsfaktoren (Zustandszahl × Brennwert)
        $this->factors      = new ConversionFactorService($this->settings, $this->i18n);
        $this->consumption  = new ConsumptionService(
            $this->store, $this->meters, $this->readings, $this->contracts, $this->settings,
            $this->i18n, $this->regression, $this->deliveryConsumption, $this->factors
        );
        $this->consumption->attachResultCache($this->results);   // v3.14.0 (B1)
        $this->weather      = new WeatherService();
        $this->temperatures = new TemperatureService($this->store, $this->settings, $this->weather, $this->climate, $this->i18n);
        $this->forecasts    = new ForecastService(
            $this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n
        );
        $this->anomalies    = new AnomalyService($this->regression, $this->settings);
        $this->backups      = new BackupService($this->store, $this->i18n);
        // v3.4.0 (N1020) — dazu die Sicherheitshinweise (Proxy-Kopfzeile, Hostliste)
        $this->diagnostics  = new DiagnosticsService($this->store, $this->settings, fn(): array => $this->securityStatus());
        $this->readingImport = new ReadingImportService($this->readings, $this->meters, $this->i18n);
        $this->deliveries   = new DeliveryService($this->store, $this->meters, $this->i18n);
        $this->csvExport    = new CsvExportService(
            $this->consumption, $this->readings, $this->meters, $this->temperatures, $this->deliveries, $this->i18n
        );
        $this->benchmark    = new BenchmarkService($this->consumption, $this->meters, $this->settings, $this->i18n, $this->climate);
        // v3.3.0 (F1021) — Werte je Viertelstunde und was das Verschieben gebracht hat
        $this->intervals    = new IntervalService($this->store, $this->settings);
        $this->flexibility  = new FlexibilityService($this->intervals, $this->meters, $this->contracts, $this->consumption);
        $this->flexInsights = new FlexibilityInsightService($this->intervals, $this->meters, $this->contracts, $this->flexibility, $this->settings);
        $this->energyFlowDay = new EnergyFlowDayService($this->intervals, $this->meters);   // v3.5.0 (F1027) — Tagesfilm
        $this->marketPrices = new MarketPriceService($this->store, $this->i18n, null, $this->intervals);   // v3.1.0 (H6)
        $this->tariffs      = new TariffComparisonService($this->consumption, $this->contracts, $this->meters, $this->i18n, $this->marketPrices, $this->flexibility);
        $this->tariffSwitch = new TariffSwitchService($this->forecasts, $this->contracts, $this->meters, $this->i18n, $this->marketPrices, $this->settings);
        // v3.15.0 (B4, E56) — Lohnt sich ein dynamischer Tarif? (liest nur)
        $this->dynamicTariff = new \Energietracker\Services\DynamicTariffService($this->consumption, $this->contracts, $this->meters,
            $this->marketPrices, $this->flexibility, $this->settings);
        // v3.15.0 (B3, E54) — § 14a: Modul 1 oder 2? (liest nur; dieselbe Rechnung für die Werkstatt)
        // v3.15.0 (b3b, #89) — dazu Viertelstunden (Netzbezug mit PV) und der dynamische Tarif nur für das Gerät
        // v3.15.0 (W4) — die Naht für die Wärmepumpe ohne eigenen Zähler (b3b-F7) mit der Schätzung von K1-2 (Heizanteil aus dem
        // Sommer am Hausanschluss); die Closure bindet spät, die Werkstatt entsteht weiter unten
        $this->workshopPara14a = new \Energietracker\Services\WorkshopPara14a($this->consumption, $this->meters, $this->settings);
        $this->para14a = new \Energietracker\Services\Para14aService($this->meters, $this->contracts, $this->consumption, $this->settings, $this->flexibility,
            $this->intervals, $this->dynamicTariff, fn(array $m, int $y, string $t): ?array => $this->workshopPara14a->estimate($m, $y, $t));
        $this->recommendations = new RecommendationService($this->store, $this->meters, $this->consumption, $this->settings, $this->benchmark, $this->deliveries, $this->i18n);
        $this->reminders    = new ReminderService($this->store, $this->settings, $this->i18n);
        // F1005 + N1003 (v1.7.0)
        $this->stromSaldo   = new StromSaldoService($this->consumption);
        $this->pvSummary    = new PvSummaryService($this->consumption, $this->settings);
        $this->health       = new HealthCheckService($this->store);
        // F1007 (v1.7.4)
        $this->demo         = new DemoService($this->store, $this->backups, $this->i18n);
        // F1009 — HA-Anbindung: Token-Auth + idempotenter Push-Ingest.
        $this->auth         = new AuthService($this->store);
        // v3.14.0 — Home Assistant liest ohne Token (offener Modus, App für Home Assistant): Zeitpunkt merken, eine Regel
        // „verbunden“ für Verbindungen, Liste und Hauszustand (Token angelegt oder in den letzten 7 Tagen gelesen)
        $this->haReads      = new \Energietracker\Services\HomeAssistant\ReadMarker($this->store);
        // v3.6.0 — Personenverzeichnis: fortlaufende Nummer, Löschvermerk, im Backup
        $this->people       = new \Energietracker\Services\PeopleService($this->store);
        $this->people->attachAccounts(fn(): array => $this->auth->accounts());
        $this->auth->attachIdAdoption(fn(string $name): ?string => $this->people->adoptableId($name));
        $this->backups->beforeExport(fn() => $this->people->all());
        $this->ingest       = new IngestService($this->meters, $this->readings, $this->i18n, $this->store, $this->intervals);
        // v3.1.0 (Paket H1) — Agenda, Kalender, Kennzahlen für Home Assistant
        $this->instance     = new InstanceService($this->store);
        // v3.1.0 (Paket H3) — Verbrauch je Zeitraum, Mietverhältnis
        $this->periods      = new PeriodService($this->store, $this->meters, $this->i18n);
        $this->tenancies    = new TenancyService($this->store, $this->meters, $this->i18n);
        $this->tenancyBudget = new TenancyBudgetService($this->tenancies, $this->meters, $this->consumption, $this->i18n);
        // v3.1.0 (Paket H4) — CO₂-Preis im Brennstoff, Aufteilung Mieter/Vermieter
        $this->co2Costs     = new Co2CostService($this->store, $this->settings, $this->meters, $this->consumption,
            $this->contracts, $this->i18n, $this->tenancies);
        $this->co2Split     = new Co2SplitService($this->co2Costs, $this->tenancies, $this->settings, $this->i18n);
        $this->evCharging   = new EvChargingReportService($this->meters, $this->readings, $this->consumption, $this->settings, $this->i18n);
        $this->heatPumps    = new HeatPumpService($this->meters, $this->consumption);
        // v3.1.0 (Paket H8) — Zeitreihen aus Portalen, Einordnung mit eigenen Vergleichswerten
        $this->seriesImport = new SeriesImportService($this->readingImport, $this->readings, $this->meters, $this->periods, $this->settings, $this->i18n, $this->intervals);
        $this->references   = new ReferenceService($this->consumption, $this->meters, $this->settings);
        // v3.1.0 (Paket H5) — Versorgerrechnungen
        $this->bills        = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $this->agenda       = new AgendaService($this->settings, $this->meters, $this->readings, $this->contracts,
            $this->consumption, $this->reminders, $this->recommendations, $this->i18n, $this->tenancies, $this->co2Split);
        $this->calendar     = new CalendarService($this->agenda, $this->settings, $this->instance, $this->i18n);
        $this->calendar->attachContracts($this->contracts);   // v3.15.0 (B1, #83) — Abschläge für den Kalender in Home Assistant
        $this->summary      = new SummaryService($this->settings, $this->meters, $this->readings, $this->consumption,
            $this->forecasts, $this->deliveries, $this->pvSummary, $this->stromSaldo, $this->agenda, $this->instance, $this->i18n);
        // v3.1.0 (Paket H2) — Belege und Texterkennung im Heimnetz
        $this->attachments  = new AttachmentService($this->store, $this->settings, $this->i18n);
        $this->ocr          = new OcrService($this->settings, $this->attachments);
        // v3.2.0 (F1022) — Ladevorgänge aus evcc (CSV oder Abruf im Heimnetz)
        $this->evcc         = new EvccService($this->store, $this->meters, $this->readings, $this->readingImport, $this->settings);
        $this->flexInsights->attachSessions($this->evcc);   // v3.6.0 — Ladefenster des Autos aus den Steckzeiten
        // v3.4.0 (F1025) — Jahresbericht für alle: ein Datenmodell für PDF und
        // Druckansicht, Empfehlungen mit Priorität, € und Frist
        $this->reportModel  = new ReportModelService($this->meters, $this->consumption, $this->contracts, $this->settings, $this->i18n,
            $this->benchmark, $this->recommendations, new ReportAdviceService($this->i18n), $this->agenda, $this->pvSummary,
            $this->heatPumps, $this->flexibility, $this->evcc, $this->evCharging, $this->tenancies, $this->tenancyBudget,
            $this->co2Split, $this->bills, $this->tariffSwitch, $this->deliveries, $this->forecasts);
        $this->reports      = new PdfReportService($this->meters, $this->consumption, $this->settings, $this->benchmark,
            $this->recommendations, $this->i18n, $this->reportModel);
        // v3.4.0 (F1024) — Erledigt mit Verlauf: wer hat einen Hinweis wann
        // erledigt. Die Dienste, die Hinweise erledigen (von Hand oder durch
        // neue Daten), schreiben dorthin; Rückgängig stellt über sie zurück.
        $this->activity     = new ActivityService($this->store, $this->settings, $this->i18n, fn(): ?array => $this->actor());
        foreach ([$this->readings, $this->deliveries, $this->tenancies, $this->contracts, $this->reminders,
                  $this->recommendations, $this->agenda] as $svc) $svc->attachActivity($this->activity);
        $this->activity->attach($this->reminders, $this->contracts, $this->recommendations);
        $this->activity->setTankProbe(fn(string $u, string $m): bool => $this->recommendations->tankLow($u, $m));
        // v3.5.0 — Zuständig an Terminen (F1028), Abrechnung erwartet (F1029),
        // Verlauf auch für Zeiträume und geänderte Abrechnungen (Nachtrag F1024)
        // v3.6.0 — aus dem Personenverzeichnis (auch gelöschte, `deleted: true`);
        // der Verwalter aus der Zeit vor v3.2 steht nur in auth.json
        $findPerson = function (string $id): ?array {
            $p = $this->people->find($id);
            if ($p !== null) return $p;
            $u = $this->auth->userById($id);
            return $u === null ? null : ['id' => (string)$u['id'], 'name' => (string)($u['name'] ?? '')];
        };
        $this->reminders->attachPeople($findPerson);
        // v3.7.0 — Zuständig an Zählern und Verträgen; Termine und Fristen erben
        // (eigene → Vertrag → Zähler), Kalender je Person
        $this->responsibility = new \Energietracker\Services\ResponsibilityService($this->store);
        $this->responsibility->attachPeople($findPerson);
        foreach ([$this->meters, $this->contracts, $this->reminders, $this->agenda, $this->calendar] as $svc) {
            $svc->attachResponsibility($this->responsibility);
        }
        $this->periods->attachActivity($this->activity);
        $this->billsExpected = new BillExpectedService($this->settings, $this->meters, $this->contracts,
            $this->readings, $this->periods, $this->bills);
        $this->bills->attachActivity($this->activity);
        $this->bills->attachExpectations($this->billsExpected);
        // v3.13.0 (Paket vertrag) — Auszahlungen der Einspeisung: Verlauf, und an der Saldo-Karte erhalten und offen
        $this->feedInPayouts = new \Energietracker\Services\FeedInPayoutService($this->store, $this->meters, $this->i18n);
        $this->feedInPayouts->attachActivity($this->activity);
        $this->consumption->attachFeedInPayouts($this->feedInPayouts);
        $this->agenda->attachBillExpectations($this->billsExpected);
        // v3.9.0 (ablesung-pruefen) — Zwischenablesung prüfen: Befunde in „Zu tun“ (und damit in /api/todo)
        $this->readingChecks = new \Energietracker\Services\ReadingCheckService($this->store, $this->meters, $this->readings,
            $this->consumption, $this->settings, $this->factors);
        $this->agenda->attachReadingChecks($this->readingChecks);
        // v3.14.0 (#69, E11) — Nachholverbrauch: stehende Stände aus Home Assistant entfernen, Rückgängig im Verlauf
        $this->standingReadings = new \Energietracker\Services\StandingReadingService($this->store, $this->settings, $this->meters,
            $this->readings, $this->i18n, $this->activity);
        // v3.14.0 (Paket B3, E7 bis E10) — Umzug aus einer anderen App: Zähler und Stände, Snapshot davor, Eintrag im Verlauf
        $this->householdImport = new \Energietracker\Services\HouseholdImportService($this->store, $this->seriesImport, $this->readings,
            $this->meters, $this->readingChecks, $this->backups, $this->activity, $this->i18n);
        // v3.14.0 (Onboarding O1) — Haushalt einrichten (je Art ein Zähler, Tank), neu anfangen, Zähler samt Daten löschen
        $this->household = new \Energietracker\Services\HouseholdService($this->store, $this->backups, $this->meters, $this->settings, $this->i18n);
        $this->household->attachAccounts(fn(): array => $this->auth->accounts());   // „ganz leer“ behält Personen mit Zugang
        $this->demo->attachHousehold($this->household);   // Beispielhaushalt verlassen → leer
        // v3.6.0 — Beispieldaten: gewanderte Versorgerrechnungen nachrechnen
        $this->demo->attachBills($this->bills);
        // v3.14.0 (O1) — Personen mit Zugang zählen für „leer“ nicht als Daten (DemoService::isEmpty)
        $this->demo->attachAccounts(fn(): array => $this->auth->accounts());
        // v3.14.0 (O6, D22) — Zustand des Hauses: „leer“ nach derselben Regel wie der Beispielhaushalt, Token für Home Assistant
        $this->household->attachStateSources(fn(): bool => $this->demo->isEmpty(), fn(): array => $this->haReads->status($this->auth->status()));
        // v3.14.0 — Stufe ohne gespeicherte Wahl: „Einsteiger“ nur in einem Haus ohne Werte (Zähler allein zählen nicht)
        $this->settings->attachValuesCheck(fn(): bool => $this->demo->isEmptyApartFromMeters());
        // v3.14.0 — Stände aus Home Assistant im Beispielhaushalt: zurückgestellt, mit „Zum Stand davor“ ins eigene Haus
        $ingestHold = new \Energietracker\Services\IngestHold($this->store);
        $this->ingest->attachHold($ingestHold);
        $this->demo->attachIngestHold($ingestHold, fn(array $items): array => $this->ingest->ingestMany($items));
        // v3.6.0 (F1030, #33) — Abrechnungsperioden: eine Quelle für Ansichten, Bericht und CSV
        $this->billingPeriods = new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $this->bills);
        $this->csvExport->attachBillingPeriods($this->billingPeriods);
        $this->reportModel->attachBillingPeriods($this->billingPeriods);
        $this->reportModel->attachFlexInsights($this->flexInsights);   // v3.6.0 — Seite „Flexibilität“
        // v3.6.0 (F1031) — Prognose-Werkstatt: Szenarien auf der Prognose, liest nur
        $this->scenarios = new ScenarioService($this->forecasts, $this->consumption, $this->contracts, $this->meters,
            $this->settings, $this->tariffSwitch, $this->billingPeriods, $this->pvSummary, $this->intervals);   // v3.12.0 — PV-Werkstatt
        // v3.15.0 (W1, E58/E59) — Werkstatt: Heizung, Strom und PV des Hauses zusammen, liest nur
        $this->scenarioHousehold = new \Energietracker\Services\ScenarioHousehold($this->scenarios, $this->forecasts, $this->consumption,
            $this->meters, $this->settings, $this->pvSummary, $this->intervals);
        // v3.15.0 (K1, E83) — Werkstatt in drei Stufen: heute, nach dem Sparen, nach der Investition, liest nur
        // v3.15.0 (W4) — mit § 14a (Vorbelegung wie die Karte „§ 14a: Modul 1 oder 2?“)
        $this->scenarioStages = new \Energietracker\Services\ScenarioStages($this->scenarioHousehold, $this->scenarios, $this->consumption,
            $this->meters, $this->settings, $this->intervals, null, $this->para14a);
        // v3.9.0 (F1032, #40) — Assistent „Messkonzept“: Zähler, Gruppen, Subzähler, Verträge aus dem Aufbau
        $this->meteringConcepts = new \Energietracker\Services\MeteringConceptService($this->meters, $this->contracts, $this->settings, $this->i18n, $this->backups, $this->readings);
        // v3.15.0 (K4, E76 R1) — Werkstatt: Wie sicher ist das? (Sobol mit Owen-Verwürfelung, liest nur)
        $this->scenarioUncertainty = new \Energietracker\Services\ScenarioUncertainty($this->scenarioStages, $this->settings, $this->consumption);
        // v3.11.0 (D, #54) — Verträge widersprechen sich: Empfehlung `r_contract_conflict` (auch Abschläge
        // ein Vielfaches der Kosten im Abrechnungsjahr); (E) Zuständigkeit am Mietverhältnis
        $this->recommendations->attachContractConflicts($this->contracts, $this->billingPeriods);
        $this->tenancies->attachResponsibility($this->responsibility);

        // ── v3.11.0 (F1035) — Deine Rechte als Kunde ─────────────────────────
        // Befunde aus den Prüfungen der Fachpakete (Konzept §3), Regeln in Config\Rights, nur für
        // Länder mit Regeln (DE). Als Empfehlung der Kategorie `recht` und unter „Zu tun“ (`rights`).
        // Prüfungen melden sich an mit $this->rights->register('<check>', fn(string $today, string $country): array => …)
        // — je Paket ein eigener Absatz unten (getrennt, damit das Zusammenführen ohne Konflikt geht).
        $this->rights = new RightsService($this->settings, $this->i18n);
        $this->recommendations->attachRights($this->rights);
        $this->agenda->attachRights($this->rights);
        // v3.15.0 (#112, E78) — Hinweis „Klimanormal stammt vermutlich aus dem Beispielhaushalt“ unter „Zu tun“
        $this->agenda->attachSampleNormal(fn(): ?string => $this->demo->sampleClimateNormal());
        $this->agenda->attachAttachmentCheck(new \Energietracker\Services\AttachmentCheck($this->store));   // v3.15.1 (#142)

        // v3.15.0 (N1027, Welle 2) — Welche Prüfungen und in welcher Reihenfolge, sagt der Länderkern
        // (RightsCatalog::checks(), für Deutschland DeRights::CHECKS); hier steht je Name seine Prüfmaschine. Angemeldet
        // wird immer, unabhängig vom eingestellten Land (das Land kann sich nach dem Start ändern; RightsService::all()
        // fragt nur in Ländern mit Regeln). Deutschland ist das einzige Land mit Prüfungen.
        $rightsChecks = [];

        // Paket rechnung: bill_late (A1), bonus_missing (A4), estimate_despite_reading (A5), metering_cap (A6),
        // fee_notice_deadline (A7, Paketschnitt: gehört zu rechnung)
        $billChecks = new \Energietracker\Services\Rights\BillChecks($this->bills, $this->contracts, $this->meters, $this->readings, $this->consumption);
        $rightsChecks['bill_late'] = fn(string $today, string $country): array => $billChecks->late($today, $country);
        $rightsChecks['bonus_missing'] = fn(string $today, string $country): array => $billChecks->bonus($today, $country);
        $rightsChecks['estimate_despite_reading'] = fn(string $today, string $country): array => $billChecks->estimate($today, $country);
        $rightsChecks['metering_cap'] = fn(string $today, string $country): array => $billChecks->metering($today, $country);
        $rightsChecks['fee_notice_deadline'] = fn(string $today, string $country): array => $billChecks->feeNotice($today, $country);

        // Paket vertrag: advance_high (A2), special_termination (A3)
        $contractChecks = new \Energietracker\Services\Rights\ContractChecks($this->contracts, $this->meters, $this->consumption,
            $this->bills, $this->billingPeriods, $this->i18n);
        $rightsChecks['advance_high'] = fn(string $today, string $country): array => $contractChecks->advanceHigh($today, $country);
        $rightsChecks['special_termination'] = fn(string $today, string $country): array => $contractChecks->specialTermination($today, $country);

        foreach (\Energietracker\Country\Registry::for('DE')->rights()->checks() as $check) {
            $this->rights->register($check, $rightsChecks[$check]);
        }

        // Paket briefe (F1036): fünf Vorlagen, Text und PDF (POST /api/letters/render), nichts gespeichert
        $this->letters = new \Energietracker\Services\LetterService($this->rights, $this->contracts, $this->meters, $this->bills, consumption: $this->consumption, settings: $this->settings);   // v3.12.0 (m4b) — Absender aus dem Haushalt

        // ── Ende v3.11.0 (F1035) ──
        // v3.7.0 — Posteingang: lokal über die Einstellung der Texterkennung;
        // weitere Anbieter melden sich mit $this->inboxProviders->register() an
        $this->inboxProviders = new ProviderRegistry($this->settings, new LocalProvider($this->settings, $this->ocr, $this->i18n));
        $inboxProposals = new InboxProposals($this->meters, $this->contracts, $this->readings, $this->bills, $this->reminders, $this->settings);
        $inboxApplier = new InboxApplier($this->meters, $this->contracts, $this->readings, $this->bills, $this->reminders, $this->settings, $this->i18n);
        $this->inbox = new InboxService($this->store, $this->i18n, $this->attachments, $this->inboxProviders,
            $inboxProposals, $inboxApplier);
        $this->inbox->attachActivity($this->activity);
        // v3.15.0 (#82) — Gutschrift des Netzbetreibers: abgleichen und als Auszahlung der Einspeisung übernehmen
        $inboxProposals->attachFeedInPayouts($this->feedInPayouts);
        $inboxApplier->attachFeedInPayouts($this->feedInPayouts);
        // v3.7.0 (Paket betrieb) — Kernaussage je Dokument, überwachter Ordner, Akte
        $inboxProposals->attachResponsibility($this->responsibility);
        // v3.11.0 (F1035, Paket posteingang) — Termin der Sonderkündigung nur einmal: legt A3 ihn für diesen
        // Vertrag an, nicht der Posteingang (Skeptiker H1: gefragt wird A3 am Vertrag, nicht nur die Anmeldung)
        $inboxProposals->attachRights(fn(string $u, array $c, string $from, string $today): bool =>
            in_array('special_termination', $this->rights->registered(), true)
            && $contractChecks->coversPriceChange($u, $c, $from, $today, $this->rights->country()));
        $this->inbox->attachGist(new \Energietracker\Services\Inbox\Gist($this->meters, $this->contracts, $this->consumption,
            $this->bills, $this->readings, $this->tariffSwitch, $this->responsibility, $inboxProposals));
        $this->inboxFolder = new \Energietracker\Services\Inbox\FolderIntake($this->store, $this->inbox);
        $this->dossier = new \Energietracker\Services\DossierService($this->inbox, $this->attachments, $this->bills,
            $this->contracts, $this->meters, $this->readings, $this->i18n);
        $this->documents = new \Energietracker\Services\DocumentArchive($this->store, $this->inbox, $this->attachments, $this->contracts,
            $this->bills, $this->meters, $this->i18n);
        $this->dossier->attachTitles(fn(): array => $this->documents->titles());
        // v3.7.0 (Haushalt aus Dokumenten) — ein Entwurf über alle ausgelesenen Dokumente
        $this->inboxDraft = new \Energietracker\Services\InboxDraftService($this->inbox,
            new \Energietracker\Services\Inbox\HouseholdDraft($this->meters, $this->contracts, $this->readings, $this->bills, $this->reminders, $this->settings, $this->i18n, $inboxProposals),
            new \Energietracker\Services\Inbox\DraftApplier($this->meters, $this->contracts, $this->readings, $this->bills, $this->reminders, $this->settings, $this->i18n));
        $this->inboxDraft->attach($this->backups, $this->activity);

        // ── v3.7.0 (Paket cloud) — Auslesen in der Cloud (Opt-in) ───────────
        // Zwei Anschlüsse am Posteingang, Auswahl über `inbox_provider`. Sie
        // senden nur eingeschaltet, gewählt und mit Schlüssel
        // (CloudConfig::allows); der Schlüssel liegt in inbox_cloud_key.json,
        // nicht im Backup. Die Registry legt der Posteingang an, hier wird nur
        // angemeldet.
        $this->inboxCloud     = new \Energietracker\Services\Inbox\CloudConfig($this->settings, $this->store);
        $this->inboxAnthropic = new \Energietracker\Services\Inbox\AnthropicProvider($this->inboxCloud, $this->i18n);
        $this->inboxOpenAi    = new \Energietracker\Services\Inbox\OpenAiCompatibleProvider($this->inboxCloud, $this->i18n);
        $this->inboxProviders->register($this->inboxOpenAi);
        $this->inboxProviders->register($this->inboxAnthropic);
        // ── Ende v3.7.0 (Paket cloud) ──

        // Auto-migrate or initialize on first run.
        // Reihenfolge wichtig: ein komplett leeres Verzeichnis (echter
        // Erststart, z. B. frischer Docker-Container) wird per initFresh()
        // angelegt (seit v3.14.0 ohne Standard-Zähler, O1) — NICHT per
        // migrate(), das ohne Altdaten keine Grundtöpfe anlegte.
        // v2.5.3 — Start-Logik im Migrator (runOnStartup), unter der
        // Schreibsperre und mit Sicherungs-Snapshot vor jeder Migration. Die
        // Sperre verhindert, dass zwei gleichzeitige erste Anfragen nach
        // einem Update beide migrieren; runOnStartup prüft danach erneut.
        $this->writeLock = new WriteLock($this->store->rootDir());
        // v3.4.0 (N1020) — jedes Schreiben holt die Sperre (mit Frist), auch
        // das eines Abgleichs, der erst nach dem Abruf sperrt (s. LOCK_LATE)
        $this->store->setWriteGuard(fn() => $this->lockOrFail());
        $migrator = new Migrator($this->store, $this->i18n);
        // v3.12.0 — Der Gesundheitscheck ohne Sprachangabe (Container-HEALTHCHECK, Überwachung durch
        // Home Assistant) legt ein leeres Datenverzeichnis nicht an. Er kommt alle 30 Sekunden ohne
        // Accept-Language und lief oft vor dem ersten Browser: Sprache, Land, Wetterort und die Namen
        // der ersten Zähler standen dann auf Deutsch fest, auch für einen französischen Browser. Den
        // Erststart entscheidet jetzt der erste andere Aufruf (der Browser schickt seine Sprache mit).
        $healthOnPristine = $migrator->isPristine() && self::isHealthRequest()
            && !self::namesALanguage((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
        // v3.15.0 (#111) — auch für eine Reparatur ohne Schemaschritt (Migrator::needsRepair, liest nur meta.json)
        if (!$healthOnPristine && ($migrator->isPristine() || $migrator->needsMigration() || !$migrator->isAlreadyMigrated()
                || $migrator->needsRepair())) {
            $this->lockOrFail();
            try {
                // v2.7.0 — Erststart (I18N-01): Sprache und Land aus dem Browser,
                // BEVOR die Standard-Zähler ihren Namen bekommen (bis v3.13; seit v3.14.0 legt erst die
                // Einrichtung Zähler an, mit der Sprache ihrer Anfrage). Bis v2.6.0
                // begrüßte jede Neuinstallation auf Deutsch und schrieb
                // „Hauptzähler" dauerhaft in die Daten.
                $firstStart = $migrator->isPristine() ? $this->firstStartChoice($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? null) : null;
                if ($firstStart !== null) $this->i18n->setLocale($firstStart['language']);
                $result = $migrator->runOnStartup(fn(string $from): string => $this->backups->saveSnapshot(
                    'pre-migration-' . preg_replace('/[^0-9A-Za-z.]/', '', $from) . '_'
                ));
                // v3.2.0 (F1018) — eine Neuinstallation beginnt mit dem
                // Einrichtungsassistenten; nach einem Update nie
                // v3.13.0 — die Kennung der Installation gleich beim Erststart (nicht erst beim ersten Lesen von
                // Zusammenfassung, „Zu tun“ oder Kalender: ohne Schreibrecht wäre das später nicht mehr möglich)
                if (($result['action'] ?? null) === 'fresh') $this->instance->ensure();
                if ($firstStart !== null && ($result['action'] ?? null) === 'fresh') {
                    // v3.5.0 (N1022) — das Land über dieselbe Regel wie Einrichtung
                    // und Einstellungen (SettingsService::applyCountry)
                    $this->settings->applyCountry($firstStart['country']);
                    $lang = SettingsService::isDefault('language', $firstStart['language']) ? [] : ['language' => $firstStart['language']];
                    $this->settings->set($lang + ['setup_pending' => true]);
                }
                $this->logStartup($result, $dataDir);
                // v3.15.0 (#123) — nachträglich zugeordnete Dokumente: eine Zeile im Verlauf, damit es niemanden überrascht
                $assigned = (int)($result['repaired'][Migrator::REPAIR_INBOX_ASSIGNMENTS] ?? 0);
                if ($assigned > 0) {
                    try {
                        $this->activity->record(['action' => 'updated', 'subject' => ['kind' => 'inbox', 'uid' => 'inbox:assigned', 'occurrence' => 'inbox:assigned@' . date('c')],
                            'title_key' => 'activity.inbox.assigned', 'params' => ['count' => $assigned], 'by' => ['type' => 'auto']]);
                    } catch (\Throwable) {
                        // der Verlauf hält den Start nie auf
                    }
                }
            } finally {
                $this->writeLock->release();
            }
        }
        // v3.12.0 — Härtung: Geheimnis-Dateien aus früheren Versionen (0644) auf 0600;
        // ein stat je Datei, danach nichts mehr zu tun (JsonStore::SECRET_FILES)
        $this->store->protectSecrets();

        // ── v3.9.0 (F1033, #36) — Benachrichtigungen an Home Assistant (Opt-in) ──
        // Webhook-ID und Token in ha_notify_secret.json (nicht im Backup, nie im
        // Browser); gesendet wird nach der Antwort (afterResponse)
        $this->haNotify = new \Energietracker\Services\HomeAssistantNotifyService(
            new \Energietracker\Services\HomeAssistant\NotifyConfig($this->settings, $this->store),
            new \Energietracker\Services\HomeAssistant\NotifyTransport(),
            $this->store, $this->i18n, $this->instance,
            fn(int $days, string $today): array => $this->agenda->events($days, $today),
            fn(): array => $this->recommendations->all(),
            fn(): array => $this->inbox->all());
        $this->inbox->onUpload(fn(array $e) => $this->haNotify->documentArrived($e));

        $this->router = new Router();
        $this->registerRoutes();
    }

    /** v3.12.0 — geht diese Anfrage an /api/health? (vor der Anfrage-Pipeline, für den Erststart) */
    private static function isHealthRequest(): bool
    {
        return isset($_SERVER['REQUEST_URI']) && (new Request())->path === '/api/health';
    }

    /**
     * v3.12.0 — Nennt Accept-Language eine Sprache? „*“ heißt „jede Sprache“ und ist keine Angabe (so fragen Programme
     * auf Node-Basis mit dem eingebauten fetch); ebenso ein Eintrag mit q=0 („nicht gewünscht“). Leer: nein.
     */
    private static function namesALanguage(string $header): bool
    {
        foreach (explode(',', $header) as $entry) {
            $parts = explode(';', $entry);
            $tag = trim($parts[0]);
            if ($tag === '' || $tag === '*') continue;
            $q = 1.0;
            foreach (array_slice($parts, 1) as $p) {
                if (preg_match('/^\s*q\s*=\s*([0-9.]+)\s*$/i', $p, $m)) $q = (float)$m[1];
            }
            if ($q > 0) return true;
        }
        return false;
    }

    /** v2.5.3 — eine Sperre je schreibender Anfrage, s. Storage\WriteLock */
    private WriteLock $writeLock;

    /**
     * v3.4.0 (N1020) — Schreibsperre holen; ist sie innerhalb der Frist nicht
     * frei, 503 mit `Retry-After` statt unbegrenzt zu warten. Ein nicht
     * beschreibbares Datenverzeichnis meldet das Schreiben selbst.
     */
    private function lockOrFail(): void
    {
        if ($this->writeLock->acquire() || !$this->writeLock->timedOut()) return;
        throw new HttpStatusException(503, 'errors.http.busy', [], ['Retry-After' => '5'], 'write lock busy');
    }

    /**
     * v3.4.0 (N1020) — Abgleiche mit Diensten außerhalb (Texterkennung,
     * Wetter, SMARD, evcc) sperren nicht vorab: Die Texterkennung schreibt gar
     * nichts, die übrigen holen erst die Daten und sperren dann für das
     * Schreiben (JsonStore::lock()). Bis v3.3 hielt jede dieser Anfragen die
     * Sperre für die ganze Wartezeit auf den fremden Dienst — bis zu fünf
     * Minuten, in denen kein Zählerstand gespeichert werden konnte.
     */
    private const LOCK_LATE = [
        '#^/api/ocr/reading$#',
        '#^/api/temperatures/sync-open-meteo$#',
        '#^/api/market-prices/sync-smard(-intervals)?$#',
        '#^/api/utility/strom/meters/[^/]+/sync-evcc$#',
        '#^/api/forecast/scenario$#',   // v3.6.0 (F1031) — schreibt nichts
        '#^/api/forecast/scenario/household$#',   // v3.15.0 (W1) — Haushaltsrechnung, schreibt nichts
        '#^/api/forecast/scenario/stages$#',   // v3.15.0 (K1) — Werkstatt in drei Stufen, schreibt nichts
        '#^/api/forecast/scenario/stages/uncertainty$#',   // v3.15.0 (K4) — Wie sicher ist das?, schreibt nichts
        '#^/api/forecast/scenario/stages/report\.pdf$#',   // v3.15.0 (K5) — Bericht der Werkstatt als PDF, schreibt nichts
        '#^/api/inbox/[^/]+/(classify|extract)$#',   // v3.7.0 — Posteingang: erst die KI, dann schreiben
        '#^/api/metering-concept/preview$#',   // v3.9.0 (F1032) — Vorschau, schreibt nichts
        '#^/api/letters/render$#',             // v3.11.0 (F1036) — Brief, schreibt nichts
        '#^/api/mcp$#',                        // v3.12.0 (F1037) — KI: lesen ohne Sperre, Übernehmen sperrt selbst
        '#^/api/utility/[^/]+/meters/[^/]+/reading-expectations$#',   // v3.13.0 (Paket K1) — Erwartung, schreibt nichts
        '#^/api/household/import-format$#',    // v3.15.0 (Paket P6) — Format einer Datei für den Umzug, schreibt nichts
    ];

    /**
     * v3.6.0 (F1031) — POST-Routen, die nur rechnen und nichts schreiben: auch
     * mit einem API-Schlüssel erlaubt, der nur lesen darf.
     */
    private const READ_ONLY_POST = ['#^/api/forecast/scenario$#', '#^/api/metering-concept/preview$#',   // v3.9.0 — Vorschau des Messkonzepts
                                    '#^/api/forecast/scenario/household$#',   // v3.15.0 (W1) — Haushaltsrechnung
                                    '#^/api/forecast/scenario/stages$#',   // v3.15.0 (K1) — Werkstatt in drei Stufen
                                    '#^/api/forecast/scenario/stages/uncertainty$#',   // v3.15.0 (K4) — Wie sicher ist das?
                                    '#^/api/forecast/scenario/stages/report\.pdf$#',   // v3.15.0 (K5) — Bericht der Werkstatt als PDF
                                    '#^/api/letters/render$#',    // v3.11.0 (F1036) — Brief entwerfen
                                    '#^/api/utility/[^/]+/meters/[^/]+/reading-expectations$#'];   // v3.13.0 (Paket K1) — Erwartung für die CSV-Vorschau

    public static function locksLate(Request $req): bool
    {
        if ($req->method !== 'POST') return false;
        foreach (self::LOCK_LATE as $re) if (preg_match($re, $req->path)) return true;
        return false;
    }

    public static function readOnlyPost(Request $req): bool
    {
        if ($req->method !== 'POST') return false;
        foreach (self::READ_ONLY_POST as $re) if (preg_match($re, $req->path)) return true;
        return false;
    }

    /**
     * v3.13.0 — Importe mit Trockenlauf (`?dry_run=…`): Mit dem Schalter lesen sie die Datei und antworten mit der
     * Vorschau, ohne zu schreiben (der Dienst kehrt vor dem Schreiben zurück; DryRunWithoutWriteAccessTest prüft jeden
     * Weg der Liste an einem schreibgeschützten Ordner). Nur für die Prüfung „Ordner nicht beschreibbar“; die Sperre
     * holen sie wie bisher, ein Schlüssel nur zum Lesen bleibt draußen (READ_ONLY_POST).
     */
    public const DRY_RUN_POST = [
        '#^/api/utility/[^/]+/meters/[^/]+/(readings|periods)/import-csv$#',
        '#^/api/household/import-csv$#',   // v3.14.0 (Paket B3) — Umzug aus einer anderen App
        '#^/api/market-prices/import-csv$#',
        '#^/api/backup/import$#',
    ];

    /** Ein Import im Trockenlauf; ein unlesbarer Schalter ist 400 wie am Import selbst (Request::flag). */
    public static function dryRunImport(Request $req): bool
    {
        if ($req->method !== 'POST') return false;
        foreach (self::DRY_RUN_POST as $re) if (preg_match($re, $req->path)) return $req->flag('dry_run');
        return false;
    }

    /**
     * v3.4.0 (N1020) — Größe des Körpers. Ohne Anmeldung erreichbare Routen
     * (Ingest, Anmeldung) höchstens 1 MB; Backup-Import, Belege und die
     * CSV-/Zeitreihen-Importe bis 256 MB; alles andere 8 MB. Dieselbe Liste
     * steht in docker/nginx.conf (WebrootRulesTest gleicht ab).
     * v3.15.0 (Paket res) — der Backup-Import bis 1 GB (BODY_BACKUP).
     */
    public const BODY_PUBLIC = 1048576;
    public const BODY_DEFAULT = 8 * 1048576;
    public const BODY_LARGE = 256 * 1048576;
    /** v3.12.0 (Skeptiker M8) — Posteingang mit einem KI-Schlüssel: ein PDF bis 10 MB, auch als Base64 (AttachmentService::PDF_MAX) */
    public const BODY_MCP_INBOX = 14 * 1048576;
    // v3.7.0 — inbox: PDF ablegen. v3.15.0 (Paket res) — ohne backup/import: Die Route hat ihre eigene Grenze (BODY_BACKUP)
    public const LARGE_BODY_ROUTES = '#^/api/(attachments|inbox|.+/import-(csv|series|evcc))$#';
    /**
     * v3.15.0 (Paket res, L-RES) — eine Sicherung einspielen bis 1 GB: Der Import liest sie Datei für Datei
     * (BackupService::importStream), der Speicher wächst nicht mit ihr. 500 MB Belege (attachments_max_mb) ergeben rund
     * 700 MB Sicherung. Nur diese Route; alle anderen großen bleiben bei BODY_LARGE (docker/nginx.conf, WebrootRulesTest).
     */
    public const BODY_BACKUP = 1024 * 1048576;
    public const BACKUP_BODY_ROUTE = '#^/api/backup/import$#';

    public static function bodyLimit(Request $req): int
    {
        if (self::isPublic($req)) return self::BODY_PUBLIC;
        if (preg_match(self::BACKUP_BODY_ROUTE, $req->path)) return self::BODY_BACKUP;
        return preg_match(self::LARGE_BODY_ROUTES, $req->path) ? self::BODY_LARGE : self::BODY_DEFAULT;
    }

    /**
     * v3.15.0 (Paket res, L-RES) — so groß darf eine hochgeladene Sicherung hier sein, soweit PHP es weiß: die eigene Grenze
     * (BODY_BACKUP) oder `post_max_size`, wenn kleiner. Grenzen davor (Webserver, Proxy, Ingress von Home Assistant) sieht
     * PHP nicht; sie zeigen sich erst als 413, die Oberfläche nennt dann den Weg über die Datei auf dem Server.
     */
    public static function backupUploadMax(): int
    {
        $post = \Energietracker\Http\UploadBody::iniBytes((string)ini_get('post_max_size'));
        return $post > 0 ? min(self::BODY_BACKUP, $post) : self::BODY_BACKUP;
    }

    /** v3.15.0 (Paket res) — Routen, die ihren Körper selbst als Strom lesen: Die Pipeline liest und prüft ihn nicht vorab. */
    public static function streamsBody(Request $req): bool
    {
        return $req->method === 'POST' && preg_match(self::BACKUP_BODY_ROUTE, $req->path) === 1;
    }

    /**
     * v2.7.0 — Sprache und Land einer Neuinstallation aus Accept-Language:
     * Sprache (wie negotiate()), Land (Region im Header, sonst aus der
     * Sprache). Geschrieben werden danach die Werte des Länderprofils — nur,
     * was vom Default abweicht (v3.5.0: SettingsService::applyCountry, dieselbe
     * Regel wie im Einrichtungsassistenten). So greifen spätere Korrekturen der
     * Defaults auch bei neuen deutschen Installationen. Ohne Header (CLI,
     * Tests) bleibt alles deutsch.
     *
     * @return array{language:string,country:string}
     */
    private function firstStartChoice(?string $acceptLanguage): array
    {
        $language = $this->i18n->negotiate($acceptLanguage) ?? I18nService::DEFAULT_LOCALE;
        $country  = Countries::fromAcceptLanguage($acceptLanguage) ?? Countries::forLanguage($language);
        return ['language' => $language, 'country' => $country];
    }

    /**
     * v2.6.0 — Schemaversion der Daten, wenn sie von einer NEUEREN App-Version
     * stammen. Dann antwortet jede Route außer /api/health mit 503, und nichts
     * wird geschrieben (s. Migrator::dataSchemaIsNewer()).
     */
    private ?string $dataTooNew = null;

    /**
     * v3.5.0 (N1024) — Das Datenverzeichnis ist nicht beschreibbar, und die App
     * müsste beim Start anlegen oder migrieren. Wie bei $dataTooNew antwortet
     * nur /api/health (503, `data_dir_writable: false`), alle anderen Routen
     * mit 503 und einer Meldung statt 500.
     */
    private bool $dataUnwritable = false;

    /** @param array<string,mixed>|null $result aus Migrator::runOnStartup() */
    private function logStartup(?array $result, string $dataDir): void
    {
        if ($result === null) return;
        if ($result['action'] === 'unwritable') {
            $this->dataUnwritable = true;
            $uid = function_exists('posix_geteuid') ? posix_geteuid() : null;
            $gid = function_exists('posix_getegid') ? posix_getegid() : null;
            $this->logger->error('Datenverzeichnis nicht beschreibbar — Rechte am Volume anpassen', [
                'data_dir' => $dataDir,
                'uid'      => $uid,
                'gid'      => $gid,
                'hint'     => $uid !== null ? "auf dem Host: chown -R $uid:$gid <Datenordner>" : null,
            ]);
            return;
        }
        if ($result['action'] === 'too-new') {
            $this->dataTooNew = (string)$result['schema'];
            $this->logger->error('Daten stammen von einer neueren Version — Zugriff gesperrt', [
                'data_schema' => $this->dataTooNew,
                'app_schema'  => Migrator::SCHEMA_VERSION,
            ]);
            return;
        }
        if ($result['action'] === 'fresh') {
            $this->logger->info('Datenverzeichnis frisch initialisiert', ['data_dir' => $dataDir]);
            return;
        }
        if (!empty($result['snapshot_error'])) {
            $this->logger->error('Snapshot vor der Migration fehlgeschlagen', ['error' => $result['snapshot_error']]);
        }
        // v3.15.0 (#111) — Reparatur ohne Schemaschritt (Migrator::repair): je Reparatur die Zahl der Änderungen
        if ($result['action'] === 'repaired') {
            $this->logger->info('Daten repariert', ['repaired' => $result['repaired'] ?? [], 'snapshot' => $result['snapshot'] ?? null]);
            return;
        }
        $this->logger->info('Datenmigration ausgeführt', [
            'from'           => $result['from'] ?? null,
            'schema_version' => $this->store->read('meta.json', [])['schema_version'] ?? null,
            'snapshot'       => $result['snapshot'] ?? null,
        ] + (isset($result['repaired']) ? ['repaired' => $result['repaired']] : []));   // v3.15.0 (#111)
    }

    public function handle(Request $req): void
    {
        // N1010: ein Access-Log-Eintrag pro Request auf debug-Ebene
        // (im Default-Level info also stumm; ET_LOG_LEVEL=debug aktiviert ihn).
        // Methode + URI ergänzt der Logger selbst aus $_SERVER.
        $this->logger->debug('request');

        // Sprache der serverseitigen Texte, in dieser Reihenfolge:
        // 1. v3.1.0 (Review I18N-29) — `X-ET-Language`: die Sprache, die die
        //    Oberfläche auf diesem Gerät zeigt (api.js schickt sie bei jeder
        //    Anfrage). Seit die Sprache pro Gerät gilt, kann sie von der
        //    Einstellung abweichen; Bezeichnungen und Meldungen folgen ihr.
        // 2. N1007 — das `language`-Setting, die Standardsprache der Installation.
        //    Es gilt für alles ohne Header: Downloads wie PDF und CSV (laufen als
        //    Browser-Navigation, deren Accept-Language die Browsersprache ist),
        //    Home Assistant, Skripte.
        // 3. Accept-Language, solange kein gültiges Setting vorliegt.
        // v3.15.0 — die Einstellung erst lesen, wenn kein Gerät seine Sprache nennt: Scheitern die Einstellungen an einer
        // beschädigten Datei, steht die Sprache der Fehlermeldung dann schon fest (ErrorHandler, Rückfall ohne Daten)
        $device = $this->i18n->normalize($_SERVER['HTTP_X_ET_LANGUAGE'] ?? null);
        if ($device !== null) {
            $this->i18n->setLocale($device);
        } elseif (in_array($langSetting = (string)$this->settings->get('language', ''), $this->i18n->supported(), true)) {
            $this->i18n->setLocale($langSetting);
        } else {
            $negotiated = $this->i18n->negotiate($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? null);
            if ($negotiated !== null) {
                $this->i18n->setLocale($negotiated);
            }
        }

        // Common headers
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-cache, no-store, must-revalidate');
            header('X-Content-Type-Options: nosniff');
            header('Referrer-Policy: same-origin');
            header_remove('X-Powered-By');   // v2.6.0 — keine PHP-Version nach außen
        }

        // v2.6.0 — Host-Liste (opt-in, ET_ALLOWED_HOSTS) gegen DNS-Rebinding:
        // Eine fremde Domain, die auf die LAN-Adresse zeigt, wäre sonst
        // „same-origin" und läse alles. IP-Adressen und localhost gelten immer.
        // v3.4.0 (N1020) — dazu die Einstellung `allowed_hosts` (Apache und
        // Synology haben keine Umgebungsvariablen)
        if (!self::hostAllowed((string)($_SERVER['HTTP_HOST'] ?? ''), (string)$this->settings->get('allowed_hosts', ''))) {
            Response::error($this->i18n->t('errors.http.hostNotAllowed', [
                'host' => (string)($_SERVER['HTTP_HOST'] ?? ''),
            ]), 421, null, 'errors.http.hostNotAllowed');
        }
        // v2.6.0 — Daten einer neueren Version: nur /api/health antwortet.
        if ($this->dataTooNew !== null && $req->path !== '/api/health') {
            Response::error($this->i18n->t('errors.storage.dataTooNew', [
                'schema' => $this->dataTooNew, 'app' => Migrator::SCHEMA_VERSION,
            ]), 503, null, 'errors.storage.dataTooNew');
        }
        // v3.5.0 (N1024) — Datenverzeichnis nicht beschreibbar: nur /api/health antwortet.
        if ($this->dataUnwritable && $req->path !== '/api/health') {
            Response::error($this->i18n->t('errors.storage.notWritable'), 503, null, 'errors.storage.notWritable');
        }

        // v2.5.3 — schreibende Anfragen fremder Webseiten abweisen (CSRF), s. CrossSiteGuard
        if (CrossSiteGuard::isForeignWrite($req->method, $_SERVER)) {
            $this->logger->warning('Schreibende Anfrage einer fremden Webseite abgelehnt', [
                'method' => $req->method,
                'path'   => $req->path,
                'origin' => (string)($_SERVER['HTTP_ORIGIN'] ?? ''),
                'site'   => (string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''),
            ]);
            Response::error($this->i18n->t('errors.http.crossSite'), 403);
        }
        // v3.12.0 (Nachprüfung A1) — die Routen der Oberfläche unter /api/mcp/ nehmen nie einen Schlüssel an, auch
        // ohne Anmeldung: Eine KI bestätigt sich mit ihrem Schlüssel nicht selbst. Die Schnittstelle selbst ist /api/mcp.
        if (str_starts_with($req->path, '/api/mcp/') && $req->bearerToken() !== null) {
            Response::error($this->i18n->t('errors.mcp.proposal.noKey'), 403, null, 'errors.mcp.proposal.noKey');
        }
        // v2.6.0 — Anmeldung (opt-in, s. AuthService). Ohne Anmeldung bleibt
        // alles wie bisher offen.
        $this->authenticated = $this->authenticate($req);
        if (!$this->authenticated && !self::isPublic($req)) {
            Response::error($this->i18n->t('errors.auth.required'), 401, null, 'errors.auth.required');
        }
        // v3.4.0 (N1020) — der Körper wird erst jetzt gelesen, nach der
        // Anmeldung und nach der Prüfung seiner angegebenen Größe (413)
        $req->limitBody($this->mcpInboxKey !== null ? min(self::bodyLimit($req), self::BODY_MCP_INBOX) : self::bodyLimit($req));
        if ($this->readOnlyKey && !in_array($req->method, ['GET', 'HEAD', 'OPTIONS'], true) && !self::readOnlyPost($req)) {
            Response::error($this->i18n->t('errors.auth.readOnlyKey'), 403, null, 'errors.auth.readOnlyKey');
        }
        // v3.2.0 (F1023) — Mitglieder erfassen und sehen alles; Zugriff,
        // Backups einspielen und Netzadressen ändern nur Verwalter
        if ($this->role === 'member' && $this->adminOnly($req)) {
            Response::error($this->i18n->t('errors.auth.adminOnly'), 403, null, 'errors.auth.adminOnly');
        }
        // v3.12.0 — Härtung: „zuletzt benutzt“ erst jetzt, die Anfrage ist mit dem Schlüssel
        // angenommen (bis v3.11 zählte jeder Versuch). Die Sperre dafür nicht halten,
        // wenn die Anfrage sie sonst nicht oder erst später braucht.
        if ($this->usedKeyId !== null) {
            $held = $this->writeLock->isHeld();
            $this->auth->touchApiKey($this->usedKeyId);
            if (!$held) $this->writeLock->release();
        }

        // v3.12.0 — kaputtes JSON als solches melden (400 errors.http.bodyInvalid), statt es als leeren
        // Körper weiterzureichen. Die KI-Schnittstelle antwortet selbst im JSON-RPC-Format (-32700).
        // v3.15.0 (Paket res) — nicht für Routen, die ihren Körper als Strom lesen (streamsBody): Die Prüfung läse ihn ganz in
        // den Speicher; der Backup-Import meldet kaputtes JSON selbst mit demselben Schlüssel
        if (in_array($req->method, ['POST', 'PUT', 'PATCH'], true) && $req->path !== '/api/mcp' && !self::streamsBody($req) && $req->jsonBodyInvalid()) {
            Response::error($this->i18n->t('errors.http.bodyInvalid'), 400, null, 'errors.http.bodyInvalid');
        }
        // v3.13.0 (K2d) — Datenordner nicht beschreibbar (fremder Besitzer nach einem Wechsel der UID, etwa das Image
        // ohne root auf einem bestehenden Volume): Schreibwege antworten mit 503 und der Meldung, bevor sie etwas
        // anfangen; Lesen und Vorschauen, die nichts schreiben, bleiben 200. Bisher setzte nur ein Start mit Migration
        // diese Sperre ($dataUnwritable, dann für alles), ein schon eingerichteter Ordner endete beim Schreiben in 500.
        // Nicht vorab: Routen, die erst spät sperren (LOCK_LATE: Vorschauen, KI, Abgleiche; sie schreiben erst nach dem
        // Abruf und enden dann über StorageNotWritableException ebenfalls in 503), und die Anmeldung (danach bleibt Lesen).
        if (in_array($req->method, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && !self::locksLate($req)) {
            if (!self::readOnlyPost($req) && $req->path !== '/api/session' && !is_writable($this->store->rootDir())) {
                // v3.13.0 — der Trockenlauf eines Imports schreibt nichts: wie die anderen Vorschauen (bisher 503)
                if (!self::dryRunImport($req)) Response::error($this->i18n->t('errors.storage.notWritable'), 503, null, 'errors.storage.notWritable');
            }
            $this->lockOrFail();   // endet mit dem Prozess der Anfrage
        }
        // v3.9.0 (F1033) — nach der Antwort: überwachter Ordner, Benachrichtigungen an Home Assistant
        register_shutdown_function(fn() => $this->afterResponse());
        // v3.14.0 (N1006, Paket B1) — Treffer und Rechnungen der gemerkten Ergebnisse dieser Anfrage (Stufe debug)
        if ($this->results !== null) {
            $results = $this->results;
            $logger = $this->logger;
            register_shutdown_function(static fn() => $logger->debug('result cache', $results->stats()));
        }
        $this->router->dispatch($req);
    }

    /**
     * v3.15.0 (B-64, Discussion #99) — GET /api/dashboard: was die Startseite beim Laden fragt, in einer Anfrage. Bis v3.14
     * waren es rund zehn gleichzeitige; auf einem Gerät mit einem Kern und wenigen PHP-Prozessen warteten sie aufeinander,
     * und jede las die Daten neu. Jeder Teil läuft über seine eigene Route im selben Prozess (Response::capture), also mit
     * derselben Rechnung und denselben Zahlen wie einzeln; die gemerkten Zwischenergebnisse teilen sie sich. Nur lesende
     * Routen, die jede Rolle sieht (Rechte prüft die äußere Anfrage); die Zusammenfassung kommt aus SummaryService wie
     * `GET /api/summary` ohne ETag.
     *
     * Abfrage: `utilities` (Arten der Oberfläche, kommagetrennt, Reihenfolge bleibt; unbekannt → 400), `billing=1` (dazu
     * die Abrechnungsjahre der Arten mit Rechnungsprüfung). Antwort `{parts: {Schlüssel: {status, data} oder {status,
     * error, code[, detail]}}}`: `consumption.<art>`, `billing_periods.<art>`, `efficiency`, `strom_saldo`, `pv_summary`,
     * `summary`, `comparison`, `agenda` (90 Tage), `recommendations`, `inbox`, `rights`, für Lieferarten `meters.<art>`
     * und `stock_history.<art>.<zähler>` je aktivem Zähler. Ein Fehler eines Teils bleibt bei ihm.
     *
     * v3.15.0 (C2) — dazu `reminders` (für die Zahl an „Termine“), und `parts=agenda,inbox,…` wählt Teile nach ihrem Namen
     * vor dem Punkt (DASHBOARD_PARTS; unbekannt → 400 `errors.common.valueInvalid`); ohne `parts` alle. Die Seitenleiste
     * fragt ihre Teile so auf jeder Seite in einer Anfrage (bis dahin einzeln, mit Post zweimal); auf der Startseite nimmt
     * sie die Teile der Startseite mit.
     */
    private function dashboardBundle(Request $req): never
    {
        $list = trim((string)$req->queryParam('utilities', ''));
        $utils = $list === '' ? [] : array_values(array_unique(array_map('trim', explode(',', $list))));
        foreach ($utils as $u) {
            if (!\Energietracker\Config\Utilities::exists($u)) {
                Response::error($this->i18n->t('errors.common.unknownUtility', ['utility' => $u]), 400, null, 'errors.common.unknownUtility');
            }
        }
        $wanted = trim((string)$req->queryParam('parts', ''));
        $only = $wanted === '' ? null : array_values(array_unique(array_map('trim', explode(',', $wanted))));
        foreach ($only ?? [] as $p) {
            if (!in_array($p, self::DASHBOARD_PARTS, true)) {
                Response::error($this->i18n->t('errors.common.valueInvalid', ['field' => 'parts', 'value' => $p]), 400, null, 'errors.common.valueInvalid');
            }
        }
        $on = static fn(string $part): bool => $only === null || in_array($part, $only, true);
        $billing = $req->flag('billing');
        $parts = [];
        foreach ($utils as $u) {
            if ($on('consumption')) $parts["consumption.$u"] = $this->subGet("/api/utility/$u/consumption");
            if ($on('billing_periods') && $billing && \Energietracker\Config\Utilities::supportsBillCheck($u)) {
                $parts["billing_periods.$u"] = $this->subGet("/api/utility/$u/billing-periods");
            }
        }
        if ($on('efficiency')) $parts['efficiency'] = $this->subGet('/api/benchmarks/efficiency');
        if ($on('strom_saldo')) $parts['strom_saldo'] = $this->subGet('/api/strom-saldo');
        if ($on('pv_summary')) $parts['pv_summary'] = $this->subGet('/api/pv-summary');
        if ($on('summary')) {
            try {
                $parts['summary'] = ['status' => 200, 'data' => $this->summary->build(null, null)];
            } catch (\Throwable $e) {
                $parts['summary'] = self::partOf(ErrorHandler::captured($e));
            }
        }
        if ($on('comparison')) $parts['comparison'] = $this->subGet('/api/benchmarks/comparison');
        if ($on('agenda')) {
            $parts['agenda'] = $this->subGet('/api/agenda', ['days' => '90']);
        }
        if ($on('recommendations')) $parts['recommendations'] = $this->subGet('/api/recommendations');
        if ($on('inbox')) $parts['inbox'] = $this->subGet('/api/inbox');
        if ($on('rights')) {
            $parts['rights'] = $this->subGet('/api/rights');
        }
        if ($on('reminders')) $parts['reminders'] = $this->subGet('/api/reminders');
        // Tanks der Lieferarten: Zähler, dazu die Bestandskurve je aktivem Zähler
        foreach ($utils as $u) {
            if (!\Energietracker\Config\Utilities::isDelivery($u) || (!$on('meters') && !$on('stock_history'))) continue;
            $meters = $this->subGet("/api/utility/$u/meters");
            if ($on('meters')) $parts["meters.$u"] = $meters;
            if (!$on('stock_history')) continue;
            foreach (is_array($meters['data'] ?? null) ? $meters['data'] : [] as $m) {
                $id = is_array($m) ? (string)($m['id'] ?? '') : '';
                if ($id === '' || !preg_match('/^[A-Za-z0-9_-]+$/', $id) || ($m['active'] ?? true) === false) continue;
                $parts["stock_history.$u.$id"] = $this->subGet("/api/utility/$u/meters/$id/stock-history");
            }
        }
        Response::json(['parts' => $parts]);
    }

    /** v3.15.0 (C2) — Namen der Teile von GET /api/dashboard (vor dem Punkt), wählbar über `parts`. */
    public const DASHBOARD_PARTS = ['consumption', 'billing_periods', 'efficiency', 'strom_saldo', 'pv_summary', 'summary', 'comparison',
        'agenda', 'recommendations', 'inbox', 'rights', 'reminders', 'meters', 'stock_history'];

    /**
     * v3.15.0 (B-64) — eine Leseroute im selben Prozess, ihre Antwort aufgefangen (Response::capture); eine Ausnahme wie
     * der ErrorHandler (Status, Meldung, Code, Protokoll).
     *
     * @param array<string,string> $query
     * @return array<string,mixed> {status, data} oder {status, error, code[, detail]}
     */
    private function subGet(string $path, array $query = []): array
    {
        $sub = Request::internalGet($path, $query);
        return self::partOf(ErrorHandler::run(fn() => $this->router->dispatch($sub)));
    }

    /** @param array{status:int, body:array<string,mixed>} $r @return array<string,mixed> */
    private static function partOf(array $r): array
    {
        $body = $r['body'];
        if (($body['success'] ?? false) === true) return ['status' => $r['status'], 'data' => $body['data'] ?? null];
        unset($body['success']);
        return ['status' => $r['status']] + $body;
    }

    /**
     * v3.9.0 (F1033) — Arbeit nach der Antwort: der überwachte Ordner
     * (höchstens alle fünf Minuten, FolderIntake::tick) und die
     * Benachrichtigungen an Home Assistant (neue Dokumente; einmal am Tag die
     * Prüfung). Einen Zeitplan hat die App nicht; jede Anfrage stößt es an, im
     * Image alle 30 Sekunden der Gesundheitscheck. Unter PHP-FPM ist die
     * Antwort dann schon beim Aufrufer (fastcgi_finish_request). Die
     * Schreibsperre der Anfrage wird vorher freigegeben: Das Warten auf Home
     * Assistant hält keinen anderen Schreibzugriff auf.
     */
    public function afterResponse(): void
    {
        $err = error_get_last();
        if ($err !== null && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) return;
        try {
            $folder = $this->inboxFolder->tickDue();
            if (!$folder && !$this->haNotify->due()) return;
            if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
            ignore_user_abort(true);
            @set_time_limit(120);
            $this->writeLock->release();
            if ($folder) {
                $this->inboxFolder->tick();
                $this->writeLock->release();
            }
            $this->haNotify->tick();
        } catch (\Throwable $e) {
            $this->logger->warning('Arbeit nach der Antwort fehlgeschlagen', ['error' => $e->getMessage()]);
        }
    }

    /** v2.6.0 — Stand der Anmeldung dieser Anfrage (für Health und /api/session). */
    private bool $authenticated = false;
    /** v2.6.0 — die Anfrage kam mit einem API-Schlüssel, der nur lesen darf. */
    private bool $readOnlyKey = false;

    /** v3.15.0 (B1, #83) — die eine schreibende Route eines Schlüssels `read_todo`: einen Punkt aus „Zu tun“ abhaken. */
    public static function todoKeyMayWrite(Request $req): bool
    {
        return $req->method === 'POST' && $req->path === '/api/todo/done';
    }
    /** v3.2.0 (F1023) — angemeldete Person dieser Anfrage (ohne Anmeldung: null) */
    private ?string $userId = null;
    /** v3.2.0 (F1023) — admin | member; ohne Anmeldung darf jeder alles (admin) */
    private string $role = 'admin';

    /**
     * v3.2.0 (F1023) — Routen nur für Verwalter: Personen, API-Schlüssel,
     * Ingest-Token und Anmeldung; Backups und Beispieldaten einspielen (beides
     * ersetzt alle Daten); Einstellungen, die die App mit anderen Adressen
     * sprechen lassen — bei diesen zählt nur eine echte Änderung: Die Seite
     * „Experte“ schickt alle ihre Felder mit, auch unveränderte Adressen.
     */
    private function adminOnly(Request $req): bool
    {
        $p = $req->path;
        if (str_starts_with($p, '/api/users') || str_starts_with($p, '/api/auth/')) return true;
        // v3.12.0 (F1037) — Protokoll und offene Vorschläge der KI
        if (str_starts_with($p, '/api/mcp/')) return true;
        if ($p === '/api/session/password') return true;
        if ($req->method === 'POST' && ($p === '/api/backup/import' || $p === '/api/demo/import'
            || preg_match('#^/api/backup/snapshots/[^/]+/restore$#', $p))) return true;
        // v3.14.0 (Paket B3, E10) — Umzug aus einer anderen App: schreibt in jeden Zähler, legt Zähler an, auch der Trockenlauf
        if ($req->method === 'POST' && $p === '/api/household/import-csv') return true;
        // v3.15.0 (Paket P6) — das Format der Datei erkennen gehört zum Umzug (liest nur, wie dessen Trockenlauf)
        if ($req->method === 'POST' && $p === '/api/household/import-format') return true;
        // v3.14.0 (Onboarding O1) — den Haushalt einrichten: legt Zähler an und setzt die Verbrauchsarten für alle
        if ($req->method === 'POST' && $p === '/api/household/setup') return true;
        // v3.15.0 (B-59, P5-F2: Server gleich Oberfläche, nur Verwaltung) — einen Zähler anlegen, wie beim Einrichten
        if ($req->method === 'POST' && preg_match('#^/api/utility/[^/]+/meters$#', $p)) return true;
        // v3.15.0 (E29) — auch die beiden Wege, die mehrere Zähler auf einmal anlegen: das Messkonzept übernehmen und den
        // Haushalt aus Dokumenten übernehmen. Ihre Vorschau schreibt nichts und bleibt offen (`POST
        // /api/metering-concept/preview`, `GET /api/inbox/draft`)
        if ($req->method === 'POST' && ($p === '/api/metering-concept' || $p === '/api/inbox/draft/apply')) return true;
        // v3.15.0 (B-59) — den Abgleich mit Open-Meteo von Hand starten (auch bei abgeschaltetem Auto-Abgleich). Der
        // Abgleich beim Start der App (`auto=1`, höchstens einmal am Tag, nur mit eingeschaltetem Auto-Abgleich) bleibt für
        // alle; mit `reload`, `start` oder `end` ist er ein Abgleich von Hand
        if ($req->method === 'POST' && $p === '/api/temperatures/sync-open-meteo') {
            $q = $req->query;
            $auto = in_array($q['auto'] ?? null, ['1', 'true'], true);
            if (!$auto || array_intersect_key($q, ['reload' => 1, 'start' => 1, 'end' => 1]) !== []) return true;
        }
        // v3.14.0 (Onboarding O1) — neu anfangen leert den Haushalt (mit Snapshot davor)
        if ($req->method === 'POST' && $p === '/api/household/reset') return true;
        // v3.14.0 (Onboarding O1) — den Beispielhaushalt verlassen ersetzt den Haushalt (Stand davor oder leer)
        if ($req->method === 'POST' && $p === '/api/demo/leave') return true;
        // v3.14.0 — einen Zähler samt Daten löschen (Ablesungen, Verträge, Rechnungen …): Der Rückweg ist die Sicherung
        // davor, und die spielt nur ein Verwalter ein. Ohne Daten löscht ein Mitglied weiter. Ein unlesbarer Schalter
        // zählt als gesetzt (403 vor 400).
        if ($req->method === 'DELETE' && preg_match('#^/api/utility/[^/]+/meters/[^/]+$#', $p)) {
            try {
                if ($req->flag('with_data')) return true;
            } catch (\Throwable) {
                return true;
            }
        }
        // v3.4.0 (N1020) — auch Snapshots löschen: Darunter sind die
        // Sicherungen vor einem Import (pre-restore-*), der Rückweg
        if ($req->method === 'DELETE' && preg_match('#^/api/backup/snapshots/[^/]+$#', $p)) return true;
        // v3.14.0 (O6b) — Merker „Wieder in Betrieb“ (wer einspielt, schließt die Liste danach ab)
        if ($p === '/api/backup/followup') return true;
        // v3.4.0 (F1024) — den Verlauf leeren (abhaken, Rückgängig und Notiz dürfen Mitglieder)
        if ($req->method === 'DELETE' && $p === '/api/activity') return true;
        // v3.7.0 (Paket cloud) — Auslesen in der Cloud einschalten, Schlüssel, Adresse
        if ($p === '/api/inbox/cloud' && !in_array($req->method, ['GET', 'HEAD'], true)) return true;
        // v3.7.0 (Karte „Auslesen“) — Modellliste mit dem Schlüssel, Prüfung des eigenen Diensts:
        // beide fragen einen Dienst, auch wenn sie nichts ändern
        if ($p === '/api/inbox/cloud/models' || $p === '/api/inbox/local/check') return true;
        // v3.7.0 (Paket betrieb) — den überwachten Ordner liest nur ein Verwalter ein (Dateien des Servers)
        if ($p === '/api/inbox/folder') return true;
        // v3.9.0 (F1033) — Benachrichtigungen an Home Assistant: Ziel, Geheimnisse, Testnachricht
        if (str_starts_with($p, '/api/homeassistant/notify') && !in_array($req->method, ['GET', 'HEAD'], true)) return true;
        // v3.12.0 (M3) — das Land wechseln setzt die Vorgabe für alle und mit dem Profil weitere Einstellungen
        if ($req->method === 'POST' && $p === '/api/settings/country') return true;
        if (in_array($req->method, ['PATCH', 'PUT', 'POST'], true) && $p === '/api/settings' && is_array($req->body)) {
            // v3.13.0 — „Angaben für Briefe nur Verwalter“ (`letters_admin_only`): dann zählen Absender und
            // Lieferanschrift wie die Einstellungen der Verwalter
            $keys = $this->settings->get('letters_admin_only', false) === true
                ? [...self::ADMIN_SETTINGS, ...SettingsService::LETTER_KEYS] : self::ADMIN_SETTINGS;
            foreach ($keys as $k) {
                if (!array_key_exists($k, $req->body)) continue;
                if (self::adminSettingChanged($k, $req->body[$k], $this->settings->get($k, SettingsService::defaultFor($k)))) return true;
            }
        }
        return false;
    }

    /**
     * v3.12.0 — Ändert der Wert eine Verwalter-Einstellung? Typgenau verglichen: Bisher galt der Text,
     * und `(string)null` wie `(string)false` ist "". Ein Mitglied schaltete so mit `null` den
     * Wetterabgleich wieder ein, den ein Verwalter ausgeschaltet hatte (null las der Abgleich als „an“).
     * Wahrheitswerte zählen nach Support\Input::bool (eine Regel für alle Schreibwege); `null` ist eine
     * Änderung, sobald die Einstellung einen Wert hat. Ein Wert, den die Prüfung nicht lesen kann, zählt
     * ebenfalls als Änderung (403 vor 400).
     */
    public static function adminSettingChanged(string $key, mixed $new, mixed $old): bool
    {
        // v3.13.0 — Angaben für Briefe bereinigt verglichen, wie sie gespeichert werden (Zeilen, Leerraum);
        // Unlesbares zählt als Änderung (403 vor 400)
        if (in_array($key, SettingsService::LETTER_KEYS, true)) {
            $clean = SettingsService::cleanLetterValue($key, $new);
            return $clean === null || $clean !== (is_string($old) ? $old : '');
        }
        if ($new === null) return $old !== null && $old !== '';
        // v3.15.0 (B-59) — die Verbrauchsarten als Menge: Die Seite „Haushalt › Verbrauchsarten“ schickt die Liste bei
        // jedem Speichern mit; dieselben Arten (auch in anderer Reihenfolge) sind keine Änderung. Unlesbares ist eine.
        if ($key === 'active_utilities') {
            if (!is_array($new) || !array_is_list($new) || array_filter($new, fn($u) => !is_string($u)) !== []) return true;
            $o = is_array($old) ? array_values(array_filter($old, 'is_string')) : [];
            $n = array_values(array_unique($new)); sort($n);
            $o = array_values(array_unique($o)); sort($o);
            return $n !== $o;
        }
        // v3.13.0 (K2d) — Einstellungen der Benachrichtigung bereinigt verglichen, wie sie gespeichert werden (die Liste
        // der Ereignisse ohne Reihenfolge): Die Seite schickt sie unverändert mit, das ist keine Änderung
        if (str_starts_with($key, 'ha_notify_')) {
            try {
                $n = \Energietracker\Services\HomeAssistant\NotifyConfig::normalizeSetting($key, $new);
                $o = $old === null ? null : \Energietracker\Services\HomeAssistant\NotifyConfig::normalizeSetting($key, $old);
            } catch (\Throwable) {
                return true;   // unlesbar: als Änderung (403 vor 400)
            }
            if (is_array($n) && is_array($o)) { sort($n); sort($o); }
            return $n !== $o;
        }
        if (is_bool(SettingsService::defaultFor($key))) {
            $b = \Energietracker\Support\Input::bool($new);
            $o = is_bool($old) ? $old : \Energietracker\Support\Input::bool($old);
            return $b === null || $b !== $o;
        }
        if (!is_scalar($new)) return true;
        $newS = (string)$new;
        $oldS = is_scalar($old) ? (string)$old : '';
        if ($key === 'allowed_hosts') return HostList::parse($newS) !== HostList::parse($oldS);
        if ((is_int(SettingsService::defaultFor($key)) || is_float(SettingsService::defaultFor($key)))) {
            $n = \Energietracker\Support\Input::decimal($new);
            $m = \Energietracker\Support\Input::decimal($old);
            if ($n !== null && $m !== null) return abs($n - $m) > 1e-9;
        }
        return trim($newS) !== trim($oldS);
    }

    /**
     * Einstellungen, die nur Verwalter ändern (Einbettung, Adressen im Netz,
     * Hostliste; v3.4.0 (F1024) — wie lange der Verlauf aufbewahrt wird).
     */
    private const ADMIN_SETTINGS = ['frame_ancestors', 'ocr_endpoint', 'evcc_endpoint', 'allowed_hosts', 'activity_keep_months',
        // v3.7.0 — `inbox_provider`: wohin Versorgerpost zum Auslesen geht; (Paket cloud) ob Dokumente in die Cloud gehen
        'inbox_provider', 'inbox_cloud_enabled', 'inbox_cloud_provider', 'inbox_cloud_endpoint', 'inbox_cloud_model',
        // v3.9.0 (F1033) — ob und wohin Benachrichtigungen an Home Assistant gehen
        'ha_notify_enabled', 'ha_notify_target', 'ha_notify_url', 'ha_notify_service',
        // v3.10.0 (#36) — wem Verbindungen ins Heimnetz vertrauen und ob sie prüfen
        'home_ca_pem', 'home_tls_insecure',
        // v3.12.0 (F1037) — ob eine KI zugreift, ob Kennnummern und Originale mitgehen, wer eine Änderung bestätigt
        'mcp_enabled', 'mcp_share_identifiers', 'mcp_share_documents', 'mcp_apply_in_app',
        // v3.12.0 — Härtung: Verbindungen nach außen — Hinweis auf neue Versionen (GitHub), Standort und
        // Wetterabgleich (Open-Meteo bekommt die Koordinaten); der Ort steht auf derselben Karte
        'update_check', 'location_name', 'latitude', 'longitude', 'weather_auto_fill',
        // v3.12.0 (M3) — die Vorgabe für alle: Sprache, Land, Währung, Zeitzone; die eigene Sprache bleibt frei (/api/session/me)
        'language', 'country', 'currency', 'timezone',
        // v3.13.0 — ob nur Verwalter die Angaben für Briefe ändern (sonst entschiede ein Mitglied über sich selbst)
        'letters_admin_only',
        // v3.13.0 (K2d) — Härtung: die übrigen Einstellungen der Texterkennung und des Auslesens (Schnittstelle, Modelle,
        // Zeitlimits) und der Benachrichtigung an Home Assistant (Ereignisse, Uhrzeit) wirken für alle; wie ihre Karten
        // und die eigene Route der Benachrichtigung nur für Verwalter
        'ocr_api', 'ocr_model', 'ocr_timeout_s', 'inbox_model', 'inbox_timeout_s', 'inbox_cloud_timeout_s',
        'ha_notify_events', 'ha_notify_hour',
        // v3.13.0 — Speicher für Belege: eine Grenze für den ganzen Haushalt, wie die übrigen Einstellungen für alle
        'attachments_max_mb',
        // v3.15.0 (B-59, P5-F2) — die Verbrauchsarten für alle, wie beim Einrichten (bis v3.14 auch für Mitglieder); dieselben
        // Arten in anderer Reihenfolge sind keine Änderung (adminSettingChanged)
        'active_utilities',
        // v3.15.0 (#104, W2-92) — Posteingang ausblenden: gilt für den ganzen Haushalt und für die KI-Schnittstelle
        'inbox_hidden',
        // v3.14.0 — die Antworten der Einrichtung, die der Verwalter macht (ein Mitglied schließt den Assistenten mit
        // „Meine Einstellungen“ ab und schreibt keine davon); mit `setup_pending: false` schaltete ein Mitglied bisher den
        // Assistenten eines leeren Hauses ab. „Ganz leer“ behält sie nicht (HouseholdService::KEEP_SETTINGS): Die
        // Einrichtung beginnt dort neu.
        'setup_pending', 'setup_persona', 'setup_way', 'setup_source', 'setup_equipment'];

    /**
     * v3.13.0 (K2d) — Einstellungen, die auch Mitglieder ändern: Rechnung, Anzeige, Haushalt, Erinnerungen. Jeder
     * Schlüssel des SettingsService steht in genau einer der beiden Listen (oder ist eine Angabe für Briefe, die am
     * Schalter `letters_admin_only` hängt); SettingsRoleMapTest prüft das, damit ein neuer Schlüssel nicht still für
     * Mitglieder offen ist.
     */
    private const MEMBER_SETTINGS = ['gas_conversion_factors', 'hdd_base_temp', 'co2_gas', 'co2_strom', 'co2_strom_years', 'co2_wasser',
        'min_days_period', 'min_hdd_regression', 'blend_max', 'forecast_months', 'min_temp_days_forecast', 'forecast_model', 'dashboard_months',
        'alert_days_since_reading', 'alert_days_unchanged_ingest', 'anomaly_threshold', 'wasser_personen_anzahl', 'wasser_personen_referenz',
        'billing_cycle_anchor_gas', 'billing_cycle_anchor_strom', 'billing_cycle_anchor_wasser', 'billing_cycle_anchor_fernwaerme',
        'billing_cycle_anchor_heizoel', 'billing_cycle_anchor_pellets', 'billing_cycle_anchor_pv_einspeisung', 'advance_counting', 'advance_due_day',
        'contract_remind_days_1', 'contract_remind_days_2', 'contract_remind_days_3', 'wasser_sparindex_gut', 'wasser_sparindex_warnung',
        'gas_cv_unit', 'co2_price_eur_t_years', 'co2_price_scenario_eur_t', 'co2_price_scenario_from',
        'co2_pv_avoided', 'pv_assumed_self_consumption_pct', 'reference_strom_kwh', 'reference_heat_kwh_m2', 'reference_source',
        'warmwasser_elektrisch', 'support_hint', 'env_name', 'ui_level',
        // v3.15.0 (#104) — Technik und Anbindungen zeigen: wie die Stufe (ohne Anmeldung gilt sie für die Installation)
        'ui_tech',
        'flex_heat_pump_share_pct',
        'flex_washer_cycles_per_week', 'flex_washer_kwh_per_cycle', 'flex_dishwasher_cycles_per_week', 'flex_dishwasher_kwh_per_cycle',
        'flex_ev_plugged_from', 'flex_ev_plugged_until', 'wohnflaeche_m2', 'baujahr', 'gebaeudetyp', 'beheizter_keller', 'warmwasser_dezentral',
        'wohnverhaeltnis', 'waerme_energietraeger', 'warmwasser_temp_c', 'warmwasser_energietraeger', 'heizoel_kwh_per_l', 'pellets_kwh_per_kg',
        'co2_heizoel', 'co2_pellets', 'co2_fernwaerme', 'segmented_split_mode', 'segmented_fixed_split', 'delivery_baseload_share',
        'tank_warn_pct', 'reminder_warn_days_before', 'reminder_overdue_days', 'recommendation_anomaly_sigma', 'recommendation_trend_pct_year',
        'confidence_band_sigma', 'efficiency_class_thresholds'];

    /** v3.2.0 — Person dieser Anfrage (öffentlich, mit Einstellungen), sonst null. */
    public function currentUser(): ?array
    {
        if ($this->userId === null) return null;
        $u = $this->auth->userById($this->userId);
        return $u === null ? null : AuthService::publicUser($u);
    }

    /** v3.4.0 (F1024) — Name des API-Schlüssels dieser Anfrage (für den Verlauf). */
    private ?string $keyName = null;
    /** @var array{id:string, name:string, scope:string}|null v3.12.0 (Skeptiker M8) — `POST /api/inbox` mit einem KI-Schlüssel */
    private ?array $mcpInboxKey = null;
    /** v3.12.0 — Härtung: ID des API-Schlüssels, mit dem diese Anfrage angemeldet ist (für „zuletzt benutzt“) */
    private ?string $usedKeyId = null;

    /**
     * v3.4.0 (F1024) — Wer handelt (für den Verlauf): die angemeldete Person,
     * sonst der API-Schlüssel; ohne Anmeldung niemand (null).
     *
     * @return array{type:string, id?:string, name:string}|null
     */
    public function actor(): ?array
    {
        if ($this->userId !== null) {
            $u = $this->currentUser();
            return $u === null ? null : ['type' => 'person', 'id' => (string)$u['id'], 'name' => (string)$u['name']];
        }
        return $this->keyName !== null ? ['type' => 'key', 'name' => $this->keyName] : null;
    }

    /**
     * Angemeldet: Anmeldung aus, gültiges Sitzungs-Cookie, API-Schlüssel
     * (Bearer etk_…) oder — im Proxy-Modus — ein Benutzer vom
     * vertrauenswürdigen Proxy.
     */
    private function authenticate(Request $req): bool
    {
        // v3.12.0 (F1037) — /api/mcp prüft seinen Schlüssel selbst (McpController), immer,
        // auch ohne Anmeldung: Sitzung, Proxy-Benutzer und andere Schlüssel zählen dort nicht
        if ($req->path === '/api/mcp') return false;
        $mode = $this->auth->mode();
        if ($mode === 'off') {
            // v3.12.0 (Nachprüfung A1) — auch ohne Anmeldung gilt ein KI-Schlüssel nirgends sonst: Wer ihn mitschickt,
            // kommt damit nicht an Einstellungen und Daten vorbei an /api/mcp (dieselbe Regel wie unten)
            $offKey = $this->auth->apiKey($req->bearerToken());
            $aiScope = $offKey['scope'] ?? null;
            if ($aiScope !== 'mcp' && $aiScope !== 'mcp_write') {
                $this->usedKeyId = $offKey['id'] ?? null;   // v3.12.0 — Härtung: angenommen, also benutzt
                return true;
            }
        }
        // v3.1.0 (MKT-09) — Kalender-Abo: Kalender-Apps können keine Kopfzeile
        // senden, der Schlüssel steht im Link. Dort gilt NUR ein Schlüssel mit
        // Bereich `calendar` (ein `read`/`admin`-Schlüssel im Link landete in
        // Logs und Kalender-Synchronisationen), und er gilt nirgends sonst.
        $feedToken = $req->queryParam('token');
        if ($req->path === '/api/calendar.ics' && $feedToken !== null && $feedToken !== '') {
            $feedKey = $this->auth->apiKey($feedToken);
            if (($feedKey['scope'] ?? null) !== 'calendar') return false;
            $this->usedKeyId = $feedKey['id'];
            return true;
        }
        $cookie = $_COOKIE[AuthService::COOKIE] ?? null;
        $sessionUser = $this->auth->sessionUserId(is_string($cookie) ? $cookie : null);
        if ($sessionUser !== null) {
            $this->userId = $sessionUser;
            $this->role = (string)($this->auth->userById($sessionUser)['role'] ?? 'member');
            // v3.4.0 (N1020) — gleitende Verlängerung (nicht beim Abmelden selbst)
            if (!($req->method !== 'GET' && str_starts_with($req->path, '/api/session'))) {
                $renewed = $this->auth->renewedSession((string)$cookie);
                if ($renewed !== null) SessionController::cookie($renewed, $this->auth->sessionTtl());
            }
            return true;
        }
        // v3.12.0 — Härtung: nur nachschlagen; „zuletzt benutzt“ setzt handle(), wenn die Anfrage angenommen ist
        $bearerKey = $this->auth->apiKey($req->bearerToken());
        $scope = $bearerKey['scope'] ?? null;
        if ($scope === 'calendar') return false;
        // v3.7.0 (Paket betrieb) — Schlüssel „Posteingang“ (Kurzbefehl, Home Assistant):
        // darf genau eines, ein PDF ablegen; überall sonst gilt er nicht
        if ($scope === 'inbox') {
            if ($req->method !== 'POST' || $req->path !== '/api/inbox') return false;
            $this->keyName = $this->auth->apiKeyName($req->bearerToken());
            $this->usedKeyId = $bearerKey['id'];
            return true;
        }
        // v3.12.0 (F1037) — KI-Schlüssel gelten nur an /api/mcp (oben); `mcp_write` dazu fürs
        // Ablegen im Posteingang (`curl … /api/inbox`), damit ein Original ohne Base64 ankommt
        if ($scope === 'mcp' || $scope === 'mcp_write') {
            if ($scope !== 'mcp_write' || $req->method !== 'POST' || $req->path !== '/api/inbox') return false;
            $this->keyName = $this->auth->apiKeyName($req->bearerToken());
            $this->mcpInboxKey = $bearerKey;   // v3.12.0 (Skeptiker M8)
            $this->usedKeyId = $bearerKey['id'];
            return true;
        }
        // v3.15.0 (B1, #83, E75) — Schlüssel „Lesen und abhaken“ (Home Assistant): liest wie `read` und darf genau eine
        // schreibende Route, das Abhaken eines Punkts aus „Zu tun“ (`POST /api/todo/done`, s. todoKeyMayWrite); an jeder
        // anderen Route ist er ein Lese-Schlüssel. Eigener Zweig: Ohne ihn fiele er unten in den Fall „alles erlaubt“ wie
        // ein `admin`-Schlüssel.
        if ($scope === 'read_todo') {
            $this->readOnlyKey = !self::todoKeyMayWrite($req);
            $this->keyName = $this->auth->apiKeyName($req->bearerToken());
            $this->usedKeyId = $bearerKey['id'];
            return true;
        }
        if ($scope !== null) {
            $this->readOnlyKey = $scope === 'read';
            $this->keyName = $this->auth->apiKeyName($req->bearerToken());   // v3.4.0 (F1024)
            $this->usedKeyId = $bearerKey['id'];
            return true;
        }
        // v3.4.0 (N1020) — Proxy: nur die eine zuständige Kopfzeile (s.
        // AuthService::proxyHeaderMode), Personen aus Home Assistant über ihre Kennung
        $proxy = $mode === 'proxy' ? $this->auth->proxyIdentity($_SERVER) : null;
        if ($proxy === null) return false;
        $user = $this->auth->proxyUserRecord($proxy['name'], $proxy['id']);
        $this->userId = (string)$user['id'];
        $this->role = (string)($user['role'] ?? 'member');
        return true;
    }

    /**
     * v3.4.0 (N1020) — Sicherheitshinweise für Zugriff und Diagnose
     * (`GET /api/diagnostics` → `security`): Proxy-Anmeldung ohne feste
     * Kopfzeile, offener Betrieb ohne Hostliste. Den Selbsttest „liefert der
     * Webserver data/ aus?" macht der Browser.
     *
     * @return array<string,mixed>
     */
    public function securityStatus(): array
    {
        $mode = $this->auth->mode();
        $setting = HostList::parse((string)$this->settings->get('allowed_hosts', ''));
        $host = HostList::hostOf((string)($_SERVER['HTTP_HOST'] ?? ''));
        $notices = [];
        $proxyMode = AuthService::proxyHeaderMode($_SERVER);
        if ($mode === 'proxy' && $proxyMode === 'legacy') {
            $notices[] = ['code' => 'proxy_header', 'level' => 'warning', 'headers' => AuthService::LEGACY_PROXY_HEADERS];
        }
        if ($mode === 'off' && HostList::fromEnv() === [] && $setting === []) {
            $notices[] = ['code' => 'open_without_hosts', 'level' => 'warning',
                          'host' => $host !== '' && !HostList::isAddress($host) ? $host : null];
        }
        return [
            'auth_mode'     => $mode,
            'proxy_header'  => ['mode' => $proxyMode, 'header' => AuthService::configuredProxyHeader()],
            'allowed_hosts' => ['env' => HostList::fromEnv(), 'setting' => $setting],
            'current_host'  => $host,
            'notices'       => $notices,
        ];
    }

    /**
     * Ohne Anmeldung erreichbar: Ingest (eigener Token), Health (Minimalform),
     * die Anmeldung selbst und das Manifest (v3.1.0 — Browser holen es ohne
     * Cookies; es enthält keine Daten). v3.12.0 (F1037) — /api/mcp: verlangt
     * immer einen eigenen KI-Schlüssel, geprüft im McpController.
     */
    private static function isPublic(Request $req): bool
    {
        return ($req->method === 'POST' && $req->path === '/api/ingest')
            || (in_array($req->method, ['GET', 'HEAD'], true) && $req->path === '/api/health')
            || (in_array($req->method, ['GET', 'HEAD'], true) && $req->path === '/api/manifest')
            || ($req->path === '/api/session' && in_array($req->method, ['GET', 'POST', 'DELETE'], true))
            // v3.12.0 (F1037) — MCP verlangt seinen eigenen Schlüssel (McpController); GET/DELETE → 405
            || $req->path === '/api/mcp'
            || $req->method === 'OPTIONS';
    }

    /**
     * ET_ALLOWED_HOSTS: Kommaliste, `*.example.org` als Platzhalter. Leer = alle.
     * v3.4.0 (N1020) — zusammen mit der Einstellung `allowed_hosts` (beide Listen gelten).
     */
    public static function hostAllowed(string $hostHeader, string $setting = ''): bool
    {
        return HostList::allows($hostHeader, array_values(array_unique(array_merge(HostList::fromEnv(), HostList::parse($setting)))));
    }

    private function registerRoutes(): void
    {
        $r = $this->router;

        // ── Utilities listing ──
        $utilCtrl = new UtilitiesController($this->i18n);
        $r->get('/api/utilities', fn($req) => $utilCtrl->index($req));

        // ── v3.1.0 (I18N-30) — Web-App-Manifest in der Sprache des Geräts ──
        $manifestCtrl = new ManifestController($this->i18n);
        $r->get('/api/manifest', fn($req) => $manifestCtrl->show($req));

        // ── v3.4.0 (N1019) — Hilfe auf dem Server: die Doku dieses Release ──
        // Nur über die Freigabeliste (DocsService); Anmeldung wie jede Route.
        $docsCtrl = new DocsController(new DocsService(dirname(__DIR__)), $this->i18n);
        $r->get('/api/docs',       fn($req) => $docsCtrl->show($req));
        $r->get('/api/docs/asset', fn($req) => $docsCtrl->asset($req));

        // ── Meters per utility ──
        $meterCtrl = new MeterController($this->meters, $this->i18n, $this->responsibility);   // v3.7.0 — Zuständig
        // v3.14.0 (Onboarding O1) — Haushalt einrichten, neu anfangen, Zähler samt Daten löschen (HouseholdService)
        $householdCtrl = new \Energietracker\Controllers\HouseholdController($this->household);
        // v3.13.0 — Haushalt › Zähler „Alle“: Zähler und Gruppen aller Arten in einer Antwort
        $r->get('/api/meters-overview',                         fn($req) => $meterCtrl->overview($req));
        $r->get('/api/utility/{utility}/meters',                fn($req) => $meterCtrl->index($req));
        $r->post('/api/utility/{utility}/meters',               fn($req) => $meterCtrl->create($req));
        $r->get('/api/utility/{utility}/meters/{id}',           fn($req) => $meterCtrl->show($req));
        $r->patch('/api/utility/{utility}/meters/{id}',         fn($req) => $meterCtrl->update($req));
        // v3.14.0 (Onboarding O1) — `?with_data=1`: samt Ablesungen, Verträgen, Rechnungen …, Snapshot davor; ohne wie bisher
        $r->delete('/api/utility/{utility}/meters/{id}',        fn($req) => $req->flag('with_data') ? $householdCtrl->deleteMeter($req) : $meterCtrl->destroy($req));
        // v3.14.0 (Onboarding O1) — was an einem Zähler hängt (Anzahl je Art), vor dem Löschen samt Daten
        $r->get('/api/utility/{utility}/meters/{id}/dependents', fn($req) => $householdCtrl->dependents($req));
        $r->post('/api/utility/{utility}/meters/{id}/replace-device',
                                                                fn($req) => $meterCtrl->replaceDevice($req));

        // ── Zählergruppen (v1.2.0 — F1006 Meter-Topologie) ──
        $r->get('/api/utility/{utility}/meter-groups',          fn($req) => $meterCtrl->listGroups($req));
        $r->post('/api/utility/{utility}/meter-groups',         fn($req) => $meterCtrl->createGroup($req));
        // Merge-Wizard: vor der {groupId}-Route, damit „merge" nicht als id gilt.
        $r->post('/api/utility/{utility}/meter-groups/merge',   fn($req) => $meterCtrl->mergeGroup($req));
        $r->patch('/api/utility/{utility}/meter-groups/{groupId}',  fn($req) => $meterCtrl->updateGroup($req));
        $r->delete('/api/utility/{utility}/meter-groups/{groupId}', fn($req) => $meterCtrl->destroyGroup($req));

        // ── Readings ──
        $readingCtrl = new ReadingController($this->readings, $this->readingImport, $this->settings);
        $r->get('/api/utility/{utility}/readings',     fn($req) => $readingCtrl->index($req));
        $r->post('/api/utility/{utility}/readings',    fn($req) => $readingCtrl->create($req));
        $r->patch('/api/utility/{utility}/readings/{id}', fn($req) => $readingCtrl->update($req));
        $r->delete('/api/utility/{utility}/readings/{id}',fn($req) => $readingCtrl->destroy($req));
        // F-06: zähler-gebundener CSV-Bulk-Import (Body: text/plain CSV)
        $r->post('/api/utility/{utility}/meters/{id}/readings/import-csv',
                                                       fn($req) => $readingCtrl->importCsv($req));
        // F1004 (v1.6.0): Aggregat für den zentralen Zählerstand-Erfassungs-View
        $r->get('/api/readings-overview',              fn($req) => $readingCtrl->overview($req));
        // v3.9.0 (ablesung-pruefen) — Zwischenablesung prüfen (Befund eines Zählers)
        $checkCtrl = new \Energietracker\Controllers\ReadingCheckController($this->readingChecks, $this->meters, $this->i18n);
        $r->get('/api/utility/{utility}/meters/{id}/reading-checks', fn($req) => $checkCtrl->meter($req));
        // v3.13.0 (#65) — Rückfrage beim Eintragen: erwartete Menge zwischen zwei Ständen nach dem Wetter
        $r->get('/api/utility/{utility}/meters/{id}/reading-expectation', fn($req) => $checkCtrl->expectation($req));
        // v3.13.0 (Paket K1) — dieselbe Erwartung für viele Abstände (Vorschau eines CSV-Imports), schreibt nichts
        $r->post('/api/utility/{utility}/meters/{id}/reading-expectations', fn($req) => $checkCtrl->expectations($req));
        // v3.14.0 (#69, E11) — stehende Stände aus Home Assistant: erst die Liste, dann auf Klick löschen (Rechte wie Löschen)
        $standingCtrl = new \Energietracker\Controllers\StandingReadingController($this->standingReadings);
        $r->get('/api/utility/{utility}/meters/{id}/standing-readings', fn($req) => $standingCtrl->index($req));
        $r->post('/api/utility/{utility}/meters/{id}/standing-readings/remove', fn($req) => $standingCtrl->remove($req));

        // v3.1.0 (Paket H3, B2) — Verbrauch je Zeitraum
        $periodCtrl = new PeriodController($this->periods);
        $r->get('/api/utility/{utility}/periods',          fn($req) => $periodCtrl->index($req));
        $r->post('/api/utility/{utility}/periods',         fn($req) => $periodCtrl->create($req));
        $r->patch('/api/utility/{utility}/periods/{id}',   fn($req) => $periodCtrl->update($req));
        $r->delete('/api/utility/{utility}/periods/{id}',  fn($req) => $periodCtrl->destroy($req));
        $r->post('/api/utility/{utility}/meters/{id}/periods/import-csv', fn($req) => $periodCtrl->importCsv($req));

        // v3.1.0 (Paket H3, F1008) — Mietverhältnis, Abrechnungen, Budget
        $tenCtrl = new TenancyController($this->tenancies, $this->tenancyBudget);
        $r->get('/api/tenancies',                              fn($req) => $tenCtrl->index($req));
        $r->post('/api/tenancies',                             fn($req) => $tenCtrl->create($req));
        $r->patch('/api/tenancies/{id}',                       fn($req) => $tenCtrl->update($req));
        $r->delete('/api/tenancies/{id}',                      fn($req) => $tenCtrl->destroy($req));
        $r->get('/api/tenancies/{id}/budget',                  fn($req) => $tenCtrl->budget($req));
        $r->get('/api/tenancies/{id}/statements',              fn($req) => $tenCtrl->statements($req));
        $r->post('/api/tenancies/{id}/statements',             fn($req) => $tenCtrl->createStatement($req));
        $r->patch('/api/tenancies/{id}/statements/{sid}',      fn($req) => $tenCtrl->updateStatement($req));
        $r->delete('/api/tenancies/{id}/statements/{sid}',     fn($req) => $tenCtrl->destroyStatement($req));

        // v3.1.0 (Paket H4) — CO₂-Preis, Aufteilung, Anschreiben
        $co2Ctrl = new Co2Controller($this->co2Costs, $this->co2Split, $this->i18n);
        $r->get('/api/co2-costs',              fn($req) => $co2Ctrl->costs($req));
        $r->get('/api/co2-split',              fn($req) => $co2Ctrl->split($req));
        $r->get('/api/reports/co2-split.pdf',  fn($req) => $co2Ctrl->letter($req));

        // v3.1.0 (H6, MKT-14) — Ladestrom-Nachweis (Dienstwagen)
        $evCtrl = new EvChargingController($this->evCharging, $this->csvExport, $this->i18n);
        $r->get('/api/reports/ev-charging',      fn($req) => $evCtrl->json($req));
        $r->get('/api/reports/ev-charging.csv',  fn($req) => $evCtrl->csv($req));
        $r->get('/api/reports/ev-charging.pdf',  fn($req) => $evCtrl->pdf($req));

        // v3.1.0 (H7, MKT-18) — Jahresarbeitszahl der Wärmepumpe
        $hpCtrl = new HeatPumpController($this->heatPumps, $this->i18n);
        $r->get('/api/heat-pump', fn($req) => $hpCtrl->index($req));

        // v3.1.0 (H8, MKT-19) — Zeitreihe mit Spaltenzuordnung (Body: {csv, mapping})
        $siCtrl = new SeriesImportController($this->seriesImport);
        $r->post('/api/utility/{utility}/meters/{id}/import-series', fn($req) => $siCtrl->import($req));
        // v3.14.0 (Paket B3) — Umzug aus einer anderen App. Der Trockenlauf rechnet mit Ständen, die nicht auf der
        // Platte stehen: ohne die gemerkten Ergebnisse (B1), damit er sie weder liest noch füllt
        $hiCtrl = new \Energietracker\Controllers\HouseholdImportController($this->householdImport);
        // v3.14.0 (Onboarding O1) — Haushalt einrichten: je gewählter Art ein Zähler, Tank mit Größe und Bestand (nur Verwalter)
        $r->post('/api/household/setup', fn($req) => $householdCtrl->setup($req));
        // v3.14.0 (Onboarding O1) — neu anfangen (ganz leer oder Stammdaten behalten), Snapshot davor, Wort zur Bestätigung
        $r->post('/api/household/reset', fn($req) => $householdCtrl->reset($req));
        $r->post('/api/household/import-csv', function ($req) use ($hiCtrl) {
            if (self::dryRunImport($req)) $this->consumption->attachResultCache(null);
            $hiCtrl->import($req);
        });
        // v3.15.0 (Paket P6) — Erkennung am Kopf: bekanntes Format und vorbelegte Zuordnung für den Dialog
        $r->post('/api/household/import-format', fn($req) => $hiCtrl->detect($req));

        // v3.2.0 (F1022) — Ladevorgänge aus evcc: CSV-Export oder Abruf im Heimnetz
        $evccCtrl = new EvccController($this->evcc, $this->i18n);
        // v3.4.0 (F1024) — im Verlauf erledigt „evcc", nicht die Person am Knopf
        $r->post('/api/utility/strom/meters/{id}/import-evcc', function ($req) use ($evccCtrl) { $this->activity->actAs('evcc'); $evccCtrl->importCsv($req); });
        $r->post('/api/utility/strom/meters/{id}/sync-evcc',   function ($req) use ($evccCtrl) { $this->activity->actAs('evcc'); $evccCtrl->sync($req); });
        $r->get('/api/ev-sessions',                            fn($req) => $evccCtrl->sessions($req));

        // v3.3.0 (F1021) — Flexibilität bewerten: Viertelstunden, Börsenpreise, Auswertung
        $flexCtrl = new FlexibilityController($this->flexibility, $this->intervals, $this->marketPrices, $this->i18n, $this->flexInsights);
        $r->get('/api/flexibility',                         fn($req) => $flexCtrl->analyze($req));
        $r->get('/api/intervals',                           fn($req) => $flexCtrl->list($req));
        $r->delete('/api/intervals/{id}',                   fn($req) => $flexCtrl->delete($req));
        $r->post('/api/market-prices/sync-smard-intervals', fn($req) => $flexCtrl->syncSmard($req));

        // v3.5.0 (F1027) — Tagesfilm: Energiefluss eines Tages bzw. des typischen Tages je Viertelstunde
        $efCtrl = new EnergyFlowController($this->energyFlowDay, $this->i18n);
        $r->get('/api/energy-flow/days',        fn($req) => $efCtrl->days($req));
        $r->get('/api/energy-flow/day',         fn($req) => $efCtrl->day($req));
        $r->get('/api/energy-flow/typical-day', fn($req) => $efCtrl->typicalDay($req));

        // v3.1.0 (Paket H5) — Versorgerrechnungen erfassen, prüfen, buchen
        $billCtrl = new BillController($this->bills, $this->readings);
        $r->get('/api/utility/{utility}/bills',              fn($req) => $billCtrl->index($req));
        $r->post('/api/utility/{utility}/bills',             fn($req) => $billCtrl->create($req));
        $r->patch('/api/utility/{utility}/bills/{id}',       fn($req) => $billCtrl->update($req));
        $r->delete('/api/utility/{utility}/bills/{id}',      fn($req) => $billCtrl->destroy($req));
        $r->get('/api/utility/{utility}/bills/{id}/check',   fn($req) => $billCtrl->check($req));
        $r->post('/api/utility/{utility}/bills/{id}/book',   fn($req) => $billCtrl->book($req));

        // v3.13.0 (Paket vertrag) — Auszahlungen der Einspeisung
        $payoutCtrl = new \Energietracker\Controllers\FeedInPayoutController($this->feedInPayouts);
        $r->get('/api/feed-in-payouts',            fn($req) => $payoutCtrl->index($req));
        $r->post('/api/feed-in-payouts',           fn($req) => $payoutCtrl->create($req));
        $r->patch('/api/feed-in-payouts/{id}',     fn($req) => $payoutCtrl->update($req));
        $r->delete('/api/feed-in-payouts/{id}',    fn($req) => $payoutCtrl->destroy($req));

        // ── Deliveries (v1.3.0 — Heizöl/Pellets) ──
        $deliveryCtrl = new DeliveryController($this->deliveries, $this->consumption, $this->meters);
        $r->get('/api/utility/{utility}/deliveries',         fn($req) => $deliveryCtrl->index($req));
        $r->post('/api/utility/{utility}/deliveries',        fn($req) => $deliveryCtrl->create($req));
        $r->patch('/api/utility/{utility}/deliveries/{id}',  fn($req) => $deliveryCtrl->update($req));
        $r->delete('/api/utility/{utility}/deliveries/{id}', fn($req) => $deliveryCtrl->destroy($req));
        $r->get('/api/utility/{utility}/meters/{id}/stock-history',
                                                             fn($req) => $deliveryCtrl->stockHistory($req));

        // ── Contracts ──
        $contractCtrl = new ContractController($this->contracts, $this->i18n, $this->responsibility, $this->letters,   // v3.7.0 — Zuständig
            new \Energietracker\Services\NewYearPrice($this->contracts, $this->meters, $this->activity,   // v3.15.0 (C1)
                fn() => \Energietracker\Country\Registry::current($this->settings)));   // v3.15.0 (st27) — Steueränderung, wie AgendaService; erst bei Bedarf (nach der Sprachwahl)
        $r->get('/api/utility/{utility}/contracts',         fn($req) => $contractCtrl->index($req));
        $r->post('/api/utility/{utility}/contracts',        fn($req) => $contractCtrl->create($req));
        $r->get('/api/utility/{utility}/contracts/{id}',    fn($req) => $contractCtrl->show($req));
        $r->patch('/api/utility/{utility}/contracts/{id}',  fn($req) => $contractCtrl->update($req));
        $r->post('/api/utility/{utility}/contracts/{id}/prices/import-csv', fn($req) => $contractCtrl->importPrices($req));   // v3.1.0 (H6)

        // v3.1.0 (H6, B7/MKT-12) — Großhandelspreise Strom (SMARD) für den Dynamik-Check
        $mpCtrl = new MarketPriceController($this->marketPrices, $this->i18n);
        $r->get('/api/market-prices',              fn($req) => $mpCtrl->index($req));
        $r->post('/api/market-prices/import-csv',  fn($req) => $mpCtrl->importCsv($req));
        $r->post('/api/market-prices/sync-smard',  fn($req) => $mpCtrl->syncSmard($req));
        $r->delete('/api/utility/{utility}/contracts/{id}', fn($req) => $contractCtrl->destroy($req));

        // ── Consumption (monthly aggregates) ──
        // v3.15.0 (E33, B-07) — dazu BillService: Abschläge aus dem Plan je Monat ohne Zeitraum (`plan_advances`)
        $cCtrl = new ConsumptionController($this->consumption, $this->anomalies, $this->meters, $this->regression, $this->settings, $this->i18n, $this->contracts, $this->billingPeriods, $this->bills);
        $r->get('/api/utility/{utility}/consumption',              fn($req) => $cCtrl->utility($req));
        $r->get('/api/utility/{utility}/meters/{id}/consumption',  fn($req) => $cCtrl->meter($req));
        $r->get('/api/utility/{utility}/meters/{id}/contract-status', fn($req) => $cCtrl->contractStatus($req));
        // v2.5.0 — F1012: Rechnungsprüfung (nur Gas)
        $r->get('/api/utility/{utility}/meters/{id}/bill-check',      fn($req) => $cCtrl->billCheck($req));
        // v3.6.0 (F1030, #33) — Abrechnungsperioden mit Summen (Zähler, Gruppe, ganze Art)
        $r->get('/api/utility/{utility}/meters/{id}/billing-periods', fn($req) => $cCtrl->billingPeriods($req));
        $r->get('/api/utility/{utility}/billing-periods',             fn($req) => $cCtrl->utilityBillingPeriods($req));
        // v3.9.0 (#38) — Heizgrenze-Vorschlag mit Vorher/Nachher und Wirkung auf Saldo und Abschlag
        $r->get('/api/utility/{utility}/meters/{id}/heat-limit',      fn($req) => $cCtrl->heatLimit($req));

        // ── Forecast ──
        $fCtrl = new ForecastController($this->forecasts, $this->meters, $this->i18n, $this->consumption);
        $r->get('/api/utility/{utility}/meters/{id}/forecast', fn($req) => $fCtrl->forMeter($req));
        // v3.6.0 (F1031) — Prognose-Werkstatt: Szenario rechnen (liest nur)
        $scCtrl = new ScenarioController($this->scenarios, $this->meters, $this->i18n, $this->scenarioHousehold, $this->scenarioStages, $this->scenarioUncertainty);
        $r->post('/api/forecast/scenario', fn($req) => $scCtrl->compute($req));
        // v3.15.0 (K1, E83) — Werkstatt in drei Stufen (liest nur)
        $r->post('/api/forecast/scenario/stages', fn($req) => $scCtrl->stages($req));
        // v3.15.0 (K4) — Wie sicher ist das? (liest nur)
        $r->post('/api/forecast/scenario/stages/uncertainty', fn($req) => $scCtrl->uncertainty($req));
        // v3.15.0 (K5, E87) — Bericht der Werkstatt als PDF vom Server (liest nur). Kapitel 6 „Wie sicher ist das?“ rechnet
        // K4 (5. Argument: fn(array $body, ?string $today): ?array, dieselbe Antwort wie /stages/uncertainty; null = ein Satz).
        $wrCtrl = new \Energietracker\Controllers\WorkshopReportController(new \Energietracker\Services\WorkshopReportService(
            $this->scenarioStages, $this->i18n, $this->settings, $this->contracts,
            fn(array $b, ?string $d): ?array => $this->scenarioUncertainty->compute($b, $d)), $this->i18n);
        $r->post('/api/forecast/scenario/stages/report.pdf', fn($req) => $wrCtrl->pdf($req));
        // v3.15.0 (W1, E58/E59) — Werkstatt: Haushaltsrechnung (liest nur)
        $r->post('/api/forecast/scenario/household', fn($req) => $scCtrl->household($req));
        // v3.9.0 (F1032, #40) — Assistent „Messkonzept“: Vorschau (schreibt nichts) und Anlegen
        $mcCtrl = new \Energietracker\Controllers\MeteringConceptController($this->meteringConcepts, $this->i18n);
        $r->post('/api/metering-concept/preview', fn($req) => $mcCtrl->preview($req));
        $r->post('/api/metering-concept',         fn($req) => $mcCtrl->apply($req));

        // ── Temperatures ──
        $tCtrl = new TemperatureController($this->temperatures, $this->i18n, $this->settings);
        $r->get('/api/temperatures',                  fn($req) => $tCtrl->index($req));
        $r->post('/api/temperatures',                 fn($req) => $tCtrl->upsert($req));
        $r->post('/api/temperatures/import-csv',      fn($req) => $tCtrl->importCsv($req));
        $r->post('/api/temperatures/sync-open-meteo', fn($req) => $tCtrl->syncOpenMeteo($req));
        $r->get('/api/temperatures/sync-status',      fn($req) => $tCtrl->syncStatus($req));   // v3.14.0 (Paket C4a)
        $r->delete('/api/temperatures/{date}',        fn($req) => $tCtrl->delete($req));
        $r->get('/api/geocode',                       fn($req) => $tCtrl->geocode($req));   // v2.12.0

        // ── Settings / Backup / Diagnostics ──
        $sCtrl = new SettingsController($this->settings, $this->household,   // v3.14.0 (O6) — household_state
            fn(): bool => $this->role === 'admin' && !$this->readOnlyKey);
        $r->get('/api/settings',   fn($req) => $sCtrl->index($req));
        $r->patch('/api/settings', fn($req) => $sCtrl->update($req));
        $r->get('/api/countries',  fn($req) => $sCtrl->countries($req));   // v2.7.0 — Länderprofile
        $r->post('/api/settings/country', fn($req) => $sCtrl->country($req));   // v3.5.0 (N1022) — Land wechseln
        $r->get('/api/settings/default-updates', fn($req) => $sCtrl->defaultUpdates($req));   // v2.10.0

        $bCtrl = new BackupController($this->backups);
        $r->get('/api/backup/export',     fn($req) => $bCtrl->export($req));
        $r->post('/api/backup/import',    fn($req) => $bCtrl->import($req));
        $r->post('/api/backup/snapshot',  fn($req) => $bCtrl->snapshot($req));
        // v2.6.0 — Snapshots verwalten (bisher nur anlegen)
        $r->get('/api/backup/snapshots',                  fn($req) => $bCtrl->listSnapshots($req));
        $r->get('/api/backup/snapshots/{name}',           fn($req) => $bCtrl->downloadSnapshot($req));
        $r->post('/api/backup/snapshots/{name}/restore',  fn($req) => $bCtrl->restoreSnapshot($req));
        $r->delete('/api/backup/snapshots/{name}',        fn($req) => $bCtrl->deleteSnapshot($req));
        // v3.14.0 (O6b) — Merker „Wieder in Betrieb“ nach dem Einspielen: Punkt von Hand erledigt, Merker weg
        $r->post('/api/backup/followup',                  fn($req) => $bCtrl->followupDone($req));
        $r->delete('/api/backup/followup',                fn($req) => $bCtrl->followupClear($req));

        // ── CSV-Export (F-07) ──
        $exCtrl = new ExportController($this->csvExport, $this->periods);
        $r->get('/api/export/temperatures.csv',          fn($req) => $exCtrl->temperatures($req));
        $r->get('/api/export/{utility}/monthly.csv',     fn($req) => $exCtrl->monthly($req));
        $r->get('/api/export/{utility}/readings.csv',    fn($req) => $exCtrl->readings($req));
        $r->get('/api/export/{utility}/deliveries.csv',  fn($req) => $exCtrl->deliveries($req));
        $r->get('/api/export/{utility}/periods.csv',     fn($req) => $exCtrl->periods($req));   // v3.1.0

        // v3.4.0 (N1020) — die Migration aus v0.9.0 ist entfallen (wer noch eine
        // v0.9.0 hat: v3.3.0 installieren, dort migrieren, dann aktualisieren)

        $dCtrl = new DiagnosticsController($this->diagnostics);
        $r->get('/api/diagnostics', fn($req) => $dCtrl->index($req));

        // ── Benchmark (v1.3.0 — Effizienzklasse kWh/m²) ──
        $bCtrl = new BenchmarkController($this->benchmark, $this->references);
        $r->get('/api/benchmarks/efficiency', fn($req) => $bCtrl->efficiency($req));
        $r->get('/api/benchmarks/comparison', fn($req) => $bCtrl->comparison($req));   // v3.1.0 (H8, MKT-11)

        // ── Tarifvergleich (v1.3.0 — Schattenverträge) ──
        $tcCtrl = new TariffComparisonController($this->tariffs, $this->dynamicTariff);
        $r->get('/api/utility/{utility}/meters/{id}/tariff-comparison',
                                              fn($req) => $tcCtrl->compare($req));
        // v3.15.0 (B4, E56) — Lohnt sich ein dynamischer Tarif? (nur Strom)
        $r->get('/api/utility/{utility}/meters/{id}/dynamic-tariff-check',
                                              fn($req) => $tcCtrl->dynamicCheck($req));

        // ── Wechselentscheidung (v2.3.0 — Prognose gegen Angebot) ──
        $tsCtrl = new TariffSwitchController($this->tariffSwitch);
        $r->get('/api/utility/{utility}/meters/{id}/tariff-switch',
                                              fn($req) => $tsCtrl->analyze($req));
        // v3.15.0 (B3, E54) — § 14a: Modul 1 oder 2? (Wechsel prüfen, liest nur)
        $p14Ctrl = new \Energietracker\Controllers\Para14aController($this->para14a);
        $r->get('/api/para14a', fn($req) => $p14Ctrl->evaluate($req));

        // v3.1.0 (H6, #17) — Gruppenvertrag: dieselben Auswertungen für eine Zählergruppe
        $r->get('/api/utility/{utility}/meter-groups/{id}/consumption',     fn($req) => $cCtrl->meter($req));
        $r->get('/api/utility/{utility}/meter-groups/{id}/contract-status', fn($req) => $cCtrl->contractStatus($req));
        $r->get('/api/utility/{utility}/meter-groups/{id}/bill-check',      fn($req) => $cCtrl->billCheck($req));
        $r->get('/api/utility/{utility}/meter-groups/{id}/billing-periods', fn($req) => $cCtrl->billingPeriods($req));   // v3.6.0 (F1030)
        $r->get('/api/utility/{utility}/meter-groups/{id}/forecast',        fn($req) => $fCtrl->forMeter($req));
        $r->get('/api/utility/{utility}/meter-groups/{id}/tariff-switch',   fn($req) => $tsCtrl->analyze($req));
        $r->get('/api/utility/{utility}/meter-groups/{id}/heat-limit',      fn($req) => $cCtrl->heatLimit($req));   // v3.9.0 (#38)

        // ── Empfehlungen (v1.3.0 — statistische Insights) ──
        $recCtrl = new RecommendationController($this->recommendations);
        $r->get('/api/recommendations', fn($req) => $recCtrl->index($req));
        $r->post('/api/recommendations/{id}/dismiss', fn($req) => $recCtrl->dismiss($req));
        $r->delete('/api/recommendations/{id}/dismiss', fn($req) => $recCtrl->restore($req));
        // v3.11.0 (F1035) — Rechte als Kunde: alle Befunde (auch außerhalb des Fensters)
        $rightsCtrl = new RightsController($this->rights, $this->bills);
        $r->get('/api/rights', fn($req) => $rightsCtrl->index($req));
        // v3.11.0 (F1036) — Brief zu einem Befund (Text oder PDF), schreibt nichts
        $letterCtrl = new \Energietracker\Controllers\LetterController($this->letters);
        $r->post('/api/letters/render', fn($req) => $letterCtrl->render($req));

        // ── Termine/Erinnerungen (v1.3.0) ──
        $remCtrl = new ReminderController($this->reminders);
        $r->get('/api/reminders',            fn($req) => $remCtrl->index($req));
        $r->post('/api/reminders',           fn($req) => $remCtrl->create($req));
        $r->patch('/api/reminders/{id}',     fn($req) => $remCtrl->update($req));
        $r->delete('/api/reminders/{id}',    fn($req) => $remCtrl->destroy($req));
        $r->post('/api/reminders/{id}/done', fn($req) => $remCtrl->done($req));

        // ── PDF-Jahresbericht (v1.3.0) ──
        $repCtrl = new ReportController($this->reports, $this->i18n);
        $r->get('/api/reports/yearly.pdf', fn($req) => $repCtrl->yearly($req));
        $r->get('/api/reports/yearly',     fn($req) => $repCtrl->yearlyData($req));   // v3.1.0 (I18N-12)

        // v3.1.0 (Paket H1) — Agenda, Kalender-Abo, Kennzahlen für Home Assistant
        // v3.14.0 — mit dem Stand des Zwischenspeichers (ETag der Zusammenfassung)
        $agCtrl = new AgendaController($this->agenda, $this->calendar, $this->summary, $this->i18n, results: $this->results);
        $r->get('/api/agenda',        fn($req) => $agCtrl->agenda($req));
        $r->get('/api/calendar.ics',  fn($req) => $agCtrl->calendar($req));
        // v3.14.0 — liest Home Assistant (Kennung `HomeAssistant/…`), merkt die App den Zeitpunkt (höchstens stündlich)
        $r->get('/api/summary',       function ($req) use ($agCtrl) { $this->haReads->note($_SERVER['HTTP_USER_AGENT'] ?? null); $agCtrl->summary($req); });
        // v3.15.0 (B-64) — die Startseite in einer Anfrage (additiv; die Einzelrouten bleiben), s. dashboardBundle()
        $r->get('/api/dashboard',     fn($req) => $this->dashboardBundle($req));
        // v3.9.0 (F1033, #36) — Sensor „Zu tun“ und Benachrichtigungen an Home Assistant
        // (PATCH und Test nur Verwalter, adminOnly)
        $haCtrl = new \Energietracker\Controllers\HomeAssistantController($this->haNotify, $this->agenda, $this->instance, $this->settings, $this->i18n);
        $r->get('/api/todo',                         function ($req) use ($haCtrl) { $this->haReads->note($_SERVER['HTTP_USER_AGENT'] ?? null); $haCtrl->todo($req); });
        // v3.15.0 (B1, #83) — Abhaken aus Home Assistant (Schlüssel `read_todo` oder mit Schreibrecht), Kalender als JSON
        // L-B1 (G1, 15.12.) — ohne Anmeldung (keine Person, kein Schlüssel als Handelnder) steht ein Haken aus Home Assistant
        // (Kennung `HomeAssistant/…`, ReadMarker) im Verlauf als „Home Assistant“, wie ein Push des Ingest
        $r->post('/api/todo/done',                   function ($req) use ($haCtrl) {
            if ($this->actor() === null && \Energietracker\Services\HomeAssistant\ReadMarker::fromHomeAssistant($_SERVER['HTTP_USER_AGENT'] ?? null)) {
                $this->activity->actAs('home_assistant');
            }
            $haCtrl->done($req);
        });
        $r->get('/api/calendar',                     function ($req) use ($agCtrl) { $this->haReads->note($_SERVER['HTTP_USER_AGENT'] ?? null); $agCtrl->calendarJson($req); });
        $r->get('/api/homeassistant/notify',         fn($req) => $haCtrl->show($req));
        $r->patch('/api/homeassistant/notify',       fn($req) => $haCtrl->update($req));
        $r->post('/api/homeassistant/notify/test',   fn($req) => $haCtrl->test($req));

        // v3.4.0 (F1024) — Erledigt mit Verlauf: abhaken, Verlauf, Rückgängig, Notiz;
        // leeren nur Verwalter (adminOnly)
        $r->post('/api/agenda/done',  fn($req) => $agCtrl->done($req));
        $actCtrl = new ActivityController($this->activity, $this->csvExport);
        $r->get('/api/activity',              fn($req) => $actCtrl->index($req));
        $r->get('/api/activity.csv',          fn($req) => $actCtrl->csv($req));   // v3.5.0 — zum Nachweis
        $r->delete('/api/activity',           fn($req) => $actCtrl->clear($req));
        $r->post('/api/activity/{id}/undo',   fn($req) => $actCtrl->undo($req));
        $r->patch('/api/activity/{id}',       fn($req) => $actCtrl->update($req));

        // v3.1.0 (Paket H2) — Belege (Fotos, PDFs) und Texterkennung
        $attCtrl = new AttachmentController($this->attachments, $this->ocr, $this->i18n,
            fn(): array => ['size_bytes' => $this->backups->estimatedSize(), 'upload_max_bytes' => self::backupUploadMax()]);
        $r->get('/api/attachments',          fn($req) => $attCtrl->index($req));
        $r->post('/api/attachments',         fn($req) => $attCtrl->create($req));
        $r->get('/api/attachments/{id}',     fn($req) => $attCtrl->show($req));
        $r->delete('/api/attachments/{id}',  fn($req) => $attCtrl->destroy($req));
        $r->post('/api/ocr/reading',         fn($req) => $attCtrl->ocr($req));

        // v3.7.0 — Posteingang für Versorgerpost (feste Pfade vor {id})
        $inCtrl = new InboxController($this->inbox, $this->i18n, $this->inboxFolder);
        $r->get('/api/inbox',                 fn($req) => $inCtrl->index($req));
        $r->post('/api/inbox',                function ($req) use ($inCtrl) {
            if ($this->mcpInboxKey === null) $inCtrl->create($req);
            // v3.12.0 (Skeptiker M8) — mit einem KI-Schlüssel: Topf, Protokoll, auch beim Scheitern (kein PDF, zu groß)
            $log = $this->mcpInboxGuard($inCtrl);
            try {
                $inCtrl->create($req);
            } catch (\Throwable $e) {
                $status = $e instanceof \Energietracker\Http\HttpStatusException ? $e->status : 400;
                $log('error', $status, $e instanceof \Energietracker\Support\LocalizedException || $e instanceof \Energietracker\Http\HttpStatusException ? $e->key : null);
                throw $e;
            }
        });
        $r->get('/api/inbox/review',          fn($req) => $inCtrl->review($req));
        // v3.7.0 (Haushalt aus Dokumenten) — Entwurf über alle ausgelesenen Dokumente (vor {id})
        $draftCtrl = new \Energietracker\Controllers\InboxDraftController($this->inboxDraft);
        $r->get('/api/inbox/draft',           fn($req) => $draftCtrl->show($req));
        $r->post('/api/inbox/draft/apply',    fn($req) => $draftCtrl->apply($req));
        $r->post('/api/inbox/folder',         fn($req) => $inCtrl->folder($req));   // v3.7.0 (Paket betrieb) — überwachter Ordner, nur Verwalter
        $r->post('/api/inbox/queue',          fn($req) => $inCtrl->queue($req));
        $r->delete('/api/inbox/queue',        fn($req) => $inCtrl->cancelQueue($req));
        // ── v3.7.0 (Paket cloud) — Karte „Auslesen in der Cloud“ (PATCH nur Verwalter) ──
        $icCtrl = new \Energietracker\Controllers\InboxCloudController($this->inboxCloud, $this->inboxAnthropic, $this->inboxOpenAi, $this->ocr, $this->settings);
        $r->get('/api/inbox/cloud/models',    fn($req) => $icCtrl->models($req));       // v3.7.0 (Karte „Auslesen“), nur Verwalter
        $r->get('/api/inbox/local/check',     fn($req) => $icCtrl->localCheck($req));   // v3.7.0 (Karte „Auslesen“), nur Verwalter
        $r->get('/api/inbox/cloud',           fn($req) => $icCtrl->show($req));
        $r->patch('/api/inbox/cloud',         fn($req) => $icCtrl->update($req));
        $r->get('/api/inbox/{id}',            fn($req) => $inCtrl->show($req));
        $r->patch('/api/inbox/{id}',          fn($req) => $inCtrl->update($req));
        $r->delete('/api/inbox/{id}',         fn($req) => $inCtrl->destroy($req));
        $r->post('/api/inbox/{id}/classify',  fn($req) => $inCtrl->classify($req));
        $r->post('/api/inbox/{id}/extract',   fn($req) => $inCtrl->extract($req));
        $r->post('/api/inbox/{id}/apply',     fn($req) => $inCtrl->apply($req));
        $r->post('/api/inbox/{id}/remind',    fn($req) => $inCtrl->remind($req));   // v3.7.0 (Paket betrieb) — Termin zu einer Mahnung
        // v3.7.0 (Paket betrieb) — Akte je Zähler und Vertrag
        $dosCtrl = new \Energietracker\Controllers\DossierController($this->dossier, $this->i18n);
        $r->get('/api/utility/{utility}/dossier', fn($req) => $dosCtrl->show($req));
        // v3.15.0 (#124) — alle Dokumente: Liste, Name, Stellen
        $docCtrl = new \Energietracker\Controllers\DocumentController($this->documents);
        $r->get('/api/documents',             fn($req) => $docCtrl->index($req));
        $r->patch('/api/documents/{id}',      fn($req) => $docCtrl->update($req));
        $r->post('/api/documents/{id}/links/{type}/{utility}/{target}',   fn($req) => $docCtrl->attach($req));
        $r->delete('/api/documents/{id}/links/{type}/{utility}/{target}', fn($req) => $docCtrl->detach($req));

        // ── F1005 (v1.7.0) — Strom-Saldo + PV-Summary ──
        $saldoCtrl = new StromSaldoController($this->stromSaldo);
        $r->get('/api/strom-saldo', fn($req) => $saldoCtrl->index($req));
        $pvCtrl = new PvSummaryController($this->pvSummary);
        $r->get('/api/pv-summary',  fn($req) => $pvCtrl->index($req));

        // ── N1003 (v1.7.0) — Health-Check ──
        // v2.6.0 — mit Anmeldung sehen Nicht-Angemeldete nur {status, version}
        $hCtrl = new HealthController($this->health, fn(): bool => $this->authenticated);
        $r->get('/api/health', fn($req) => $hCtrl->index($req));

        // ── v3.6.0 — Hinweis auf neue Versionen (nur eingeschaltet; einmal am Tag) ──
        $ucCtrl = new UpdateCheckController(new \Energietracker\Services\UpdateCheckService(
            $this->store, $this->settings, trim((string)@file_get_contents(__DIR__ . '/../VERSION'))));
        $r->get('/api/update-check', fn($req) => $ucCtrl->check($req));

        // ── v2.6.0 — Anmeldung (opt-in) und API-Schlüssel ──
        $sessCtrl = new SessionController($this->auth, $this->i18n, fn(): bool => $this->authenticated,
            fn(): ?array => $this->currentUser(), fn(): string => $this->role,
            fn(string $id) => $this->activity->anonymize($id),   // v3.4.0 (F1024)
            // v3.5.0 (F1028); v3.6.0 — offene Termine an die löschende Person;
            // v3.7.0 — ebenso Zähler und Verträge (`records`)
            fn(string $id, bool $anon, ?array $to, string $name): array => $this->reminders->personDeleted($id, $anon, $to, $name)
                + ['records' => $this->responsibility->personDeleted($id, $anon, $to)],
            // v3.6.0 — Personenverzeichnis, „(gelöscht)“ im Verlauf, Vorschau für den Dialog
            $this->people,
            fn(string $id): int => $this->activity->markDeleted($id),
            fn(string $id, string $name): array => ['open' => $this->reminders->openCountFor($id, $name),
                                                    'done' => $this->activity->mentions($id)]
                + $this->responsibility->countFor($id));   // v3.7.0 — {meters, contracts}
        $r->get('/api/session',              fn($req) => $sessCtrl->status($req));
        $r->post('/api/session',             fn($req) => $sessCtrl->login($req));
        $r->delete('/api/session',           fn($req) => $sessCtrl->logout($req));
        $r->post('/api/session/logout-everywhere', fn($req) => $sessCtrl->logoutEverywhere($req));   // v3.4.0 (N1020)
        $r->post('/api/session/password',    fn($req) => $sessCtrl->setPassword($req));
        $r->delete('/api/session/password',  fn($req) => $sessCtrl->disable($req));
        $r->get('/api/auth/keys',            fn($req) => $sessCtrl->listKeys($req));
        $r->post('/api/auth/keys',           fn($req) => $sessCtrl->createKey($req));
        $r->delete('/api/auth/keys/{id}',    fn($req) => $sessCtrl->revokeKey($req));
        // v3.2.0 (F1023) — Benutzer im Haushalt: eigene Einstellungen, eigenes
        // Passwort; Personen verwalten nur Verwalter (adminOnly)
        $r->patch('/api/session/me',          fn($req) => $sessCtrl->updateMe($req));
        $r->post('/api/session/me/password',  fn($req) => $sessCtrl->changeMyPassword($req));
        $r->get('/api/users',                 fn($req) => $sessCtrl->listUsers($req));
        // v3.5.0 (F1028) — nur ID und Name, für die Auswahl „Zuständig“ (jede Rolle)
        $r->get('/api/people',                fn($req) => $sessCtrl->people($req));
        $r->post('/api/users',                fn($req) => $sessCtrl->createUser($req));
        $r->patch('/api/users/{id}',          fn($req) => $sessCtrl->updateUser($req));
        $r->delete('/api/users/{id}',         fn($req) => $sessCtrl->deleteUser($req));
        // v3.6.0 — Vorschau „Person löschen“: was an wen übergeht (nur Verwalter, adminOnly)
        $r->get('/api/users/{id}/handover',   fn($req) => $sessCtrl->handover($req));

        // ── F1007 (v1.7.4) — Demo-Daten-Komfort-Import ──
        $demoCtrl = new DemoController($this->demo);
        $r->get('/api/demo/status',  fn($req) => $demoCtrl->status($req));
        $r->post('/api/demo/import', fn($req) => $demoCtrl->import($req));
        // v3.14.0 (Onboarding O1) — Beispielhaushalt verlassen: Stand davor (Snapshot) oder leer
        $r->post('/api/demo/leave',  fn($req) => $demoCtrl->leave($req));

        // ── F1009 — Home-Assistant-Anbindung ──
        $authCtrl = new AuthController($this->auth, $this->i18n, $this->haReads);
        $r->get('/api/auth/token',    fn($req) => $authCtrl->status($req));
        $r->post('/api/auth/token',   fn($req) => $authCtrl->generate($req));
        $r->delete('/api/auth/token', fn($req) => $authCtrl->revoke($req));
        $ingestCtrl = new IngestController($this->ingest, $this->auth, $this->i18n);
        // v3.4.0 (F1024) — Verlauf: Home Assistant als Integration
        $r->post('/api/ingest',       function ($req) use ($ingestCtrl) { $this->activity->actAs('home_assistant'); $ingestCtrl->store($req); });

        // ── v3.12.0 (F1037) — Energietracker für deine KI (MCP) ──
        // POST /api/mcp prüft Schalter, Ursprung, Sperre, Schlüssel und Rate selbst (isPublic, LOCK_LATE);
        // Protokoll und offene Vorschläge nur für Verwalter (adminOnly)
        $mcpConfig = new \Energietracker\Services\Mcp\Config($this->settings);
        $mcpPending = null;
        $pending = function () use (&$mcpPending): \Energietracker\Services\Mcp\PendingChanges {
            return $mcpPending ??= new \Energietracker\Services\Mcp\PendingChanges($this->store->rootDir(), $this->store);
        };
        // v3.14.0 (Onboarding O3, Nachtrag O1) — Neu anfangen, Zähler samt Daten löschen, Beispielhaushalt laden oder
        // verlassen verwerfen offene Vorschläge, die auf gelöschte Daten zeigen (die Protokolle bleiben)
        $this->household->attachProposals($pending);
        // Paket protokoll: Ratenbegrenzung (data/mcp/rate.json) und Zugriffsprotokoll (data/mcp/journal.jsonl), nicht im Backup
        $mcpLimiter = new \Energietracker\Services\Mcp\RateLimiter($this->store->rootDir());
        $mcpJournal = new \Energietracker\Services\Mcp\Journal($this->store->rootDir());
        // v3.13.0 (Paket F) — eine Übernahme der KI im Verlauf zurückgenommen: der Vorschlag gilt als zurückgenommen
        // (ein zweites apply_proposal meldet es), und das Zugriffsprotokoll zeigt es mit dem Schlüsselnamen der KI
        $this->activity->onUndo(function (array $e) use ($mcpJournal, $pending, $mcpConfig): void {
            if (($e['by']['via'] ?? null) !== 'mcp') return;
            $pid = (string)($e['revert']['proposal_id'] ?? '');
            if ($pid !== '') $pending()->markUndone($pid);
            if (!$mcpConfig->enabled()) return;
            $mcpJournal->append($mcpJournal->entry(['method' => 'app/undo', 'name' => 'apply_proposal', 'result' => 'undone',
                'version' => null, 'client' => []], ['id' => '', 'name' => (string)($e['by']['name'] ?? '')], 200, 0));
        });
        $mcpCtrl = new \Energietracker\Controllers\McpController($mcpConfig, $this->auth, $this->i18n,
            fn(): \Energietracker\Services\Mcp\Server => $this->mcpServer($mcpConfig, $pending(), $mcpLimiter), $pending,
            $mcpLimiter, $mcpJournal,
            // v3.12.0 (Skeptiker M1) — Übernehmen in der App: dieselbe Fassung wie `apply_proposal`
            fn(): \Energietracker\Services\Mcp\ProposalApplier => new \Energietracker\Services\Mcp\ProposalApplier($this->mcpServices($mcpConfig, $pending())),
            fn(): ?array => $this->actor());
        $r->post('/api/mcp',          fn($req) => $mcpCtrl->handle($req));
        $r->get('/api/mcp/journal',   fn($req) => $mcpCtrl->journal($req));
        $r->get('/api/mcp/proposals', fn($req) => $mcpCtrl->proposals($req));
        // v3.12.0 (Paket oberflaeche) — Karte „KI-Assistenten“: Stand, Vorschlag ablehnen (nur Verwalter)
        $r->get('/api/mcp/status',    fn($req) => $mcpCtrl->status($req));
        $r->delete('/api/mcp/proposals/{id}', fn($req) => $mcpCtrl->rejectProposal($req));
        $r->post('/api/mcp/proposals/{id}/apply', fn($req) => $mcpCtrl->applyProposal($req));
    }

    /**
     * v3.12.0 (F1037) — der MCP-Server: Werkzeuge rufen die Dienste dieses
     * Containers (nach Klasse, Mcp\Services), dazu Schalter und Vorschläge.
     */
    private function mcpServer(\Energietracker\Services\Mcp\Config $config, \Energietracker\Services\Mcp\PendingChanges $pending,
                               ?\Energietracker\Services\Mcp\RateLimiter $limiter = null): \Energietracker\Services\Mcp\Server
    {
        $services = $this->mcpServices($config, $pending);
        return new \Energietracker\Services\Mcp\Server(
            new \Energietracker\Services\Mcp\ToolRegistry($services),
            new \Energietracker\Services\Mcp\Prompts($services, $this->i18n),
            new \Energietracker\Services\Mcp\Resources($services, $this->i18n),
            $this->i18n,
            trim((string)@file_get_contents(__DIR__ . '/../VERSION')),
            fn(\Throwable $e, string $id) => $this->logger->error('MCP: unerwarteter Fehler', [
                'error_id' => $id, 'type' => $e::class, 'file' => basename($e->getFile()), 'line' => $e->getLine(), 'message' => $e->getMessage(),
            ]),
            $limiter,
        );
    }

    /**
     * v3.12.0 (Skeptiker M8) — Ablage im Posteingang mit einem KI-Schlüssel: nur mit eingeschalteter
     * Schnittstelle, eigener Topf (RateLimiter `inbox`), kleinere Körpergrenze (BODY_MCP_INBOX), eine Zeile im
     * Zugriffsprotokoll und `source: mcp` am Eintrag. Bis dahin ohne Grenze und ohne Spur.
     */
    private function mcpInboxGuard(\Energietracker\Controllers\InboxController $ctrl): \Closure
    {
        if (\Energietracker\Services\Mcp\Config::lockedByEnv()) {
            Response::error($this->i18n->t('errors.mcp.lockedByEnv'), 403, null, 'errors.mcp.lockedByEnv');
        }
        if (!(new \Energietracker\Services\Mcp\Config($this->settings))->enabled()) {
            Response::error($this->i18n->t('errors.mcp.disabled'), 403, null, 'errors.mcp.disabled');
        }
        $key = (array)$this->mcpInboxKey;
        $journal = new \Energietracker\Services\Mcp\Journal($this->store->rootDir());
        $started = hrtime(true);
        $log = function (string $result, int $status, ?string $code = null) use ($journal, $key, $started): void {
            $journal->append($journal->entry(['method' => 'inbox/upload', 'name' => 'POST /api/inbox', 'result' => $result, 'version' => null, 'client' => [], 'code' => $code],
                $key, $status, (int)round((hrtime(true) - $started) / 1e6)));
        };
        $wait = (new \Energietracker\Services\Mcp\RateLimiter($this->store->rootDir()))->hit('inbox', (string)$key['id']);
        if ($wait !== null) {
            $log('rate_limited', 429, 'errors.mcp.rateLimited');
            if (!headers_sent()) header('Retry-After: ' . $wait);
            Response::error($this->i18n->t('errors.mcp.rateLimited', ['seconds' => $wait]), 429, null, 'errors.mcp.rateLimited');
        }
        $ctrl->source = 'mcp';
        $ctrl->onResult = fn(int $status, ?string $code) => $log($status < 400 ? 'ok' : 'error', $status, $code);
        return $log;
    }

    /** Die Dienste dieses Containers für die KI-Schnittstelle (nach Klasse), dazu Schalter und Vorschläge. */
    private function mcpServices(\Energietracker\Services\Mcp\Config $config, \Energietracker\Services\Mcp\PendingChanges $pending): \Energietracker\Services\Mcp\Services
    {
        return new \Energietracker\Services\Mcp\Services(function (string $class): ?object {
            foreach (get_object_vars($this) as $v) {
                if (is_object($v) && $v::class === $class) return $v;
            }
            return null;
        }, [$config, $pending]);
    }
}
