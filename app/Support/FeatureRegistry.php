<?php

namespace App\Support;

use App\Core\Database;
use App\Core\Auth;
use DomainException;
use Throwable;

final class FeatureRegistry
{
    private static ?array $states = null;

    public static function definitions(): array
    {
        return [
            'people' => self::feature('People records', 'Core HR', 'Employee profiles, organisation details, permissions, and core people data.', 'bi-people', true, true),
            'self_service' => self::feature('Employee self-service', 'Core HR', 'Personal details, documents, requests, payslips, and appraisals for employees.', 'bi-person-badge', true, false, ['people']),
            'attendance' => self::feature('Time and attendance', 'Time and scheduling', 'Clocking, corrections, timesheets, location rules, and time records.', 'bi-clock-history', true, false, ['people']),
            'leave' => self::feature('Leave and sickness', 'Core HR', 'Holiday, sickness, allowances, approvals, automation, and absence triggers.', 'bi-calendar2-check', true, false, ['people']),
            'documents' => self::feature('Documents and signatures', 'Documents', 'People documents, company documents, acknowledgements, expiry, and signatures.', 'bi-file-earmark-lock', true, false, ['people']),
            'rtw' => self::feature('Right to Work', 'Compliance', 'Share-code requests, checks, manual evidence, and protected PDF history.', 'bi-person-check', true, true, ['people']),
            'rtw_automated' => self::feature('Automated Right to Work checks', 'Compliance', 'Share-code submissions, reminder emails, provider checks, and immigration checks. Manual evidence and check history stay available when off.', 'bi-robot', true, false, ['rtw', 'self_service']),
            'expenses' => self::feature('Expenses', 'Finance', 'Claims, mileage, limits, receipts, approval routing, and spend reporting.', 'bi-receipt', true, false, ['people']),
            'performance' => self::feature('Performance', 'People and performance', 'Company goals, objectives, deliverables, one-to-ones, and appraisals.', 'bi-graph-up-arrow', true, false, ['people']),
            'payroll' => self::feature('Payroll', 'Finance', 'Pay structures, periods, payroll runs, payslips, and payroll exports.', 'bi-cash-stack', true, false, ['people']),
            'reports' => self::feature('Reporting and insights', 'Reporting', 'Operational reports, demographic insight, exports, and burnout indicators.', 'bi-bar-chart', true, false, ['people']),
            'workflows' => self::feature('People operations and workflows', 'Core HR', 'Sickness follow-up, custom fields, reusable processes, tasks, and onboarding checklists.', 'bi-diagram-3', true, false, ['people']),
            'surveys' => self::feature('Engagement and surveys', 'People and performance', 'Employee NPS, polls, recognition, ideas, and engagement trends.', 'bi-chat-square-heart', true, false, ['people']),
            'scheduling' => self::feature('Rotas and scheduling', 'Time and scheduling', 'Shift planning, swaps, pay rates, timesheets, project time, and budget tracking.', 'bi-calendar-week', true, false, ['people']),
            'safety' => self::feature('Health and safety', 'Compliance', 'Risk assessments, incidents, hazards, certifications, checks, and dashboards.', 'bi-shield-check', true, false, ['people']),
            'learning' => self::feature('Learning', 'Learning', 'Courses, playlists, role allocation, assessments, and progress tracking.', 'bi-mortarboard', true, false, ['people']),
            'recruitment' => self::feature('Recruitment', 'Recruitment', 'Vacancies, candidates, stages, shortlisting, and onboarding handoff.', 'bi-person-plus', true),
            'integrations' => self::feature('Integrations', 'Platform', 'Connection settings and a clear home for approved external services.', 'bi-plug', true),
            'api' => self::feature('API access', 'Platform', 'Revocable tokens and scoped JSON endpoints for approved integrations.', 'bi-braces', true, false, ['people']),
            'activity_logs' => self::feature('Activity log display', 'Platform', 'Show audit activity on dashboards and employee profiles. Recording always continues.', 'bi-activity', true, false, ['people']),
            'xero' => self::feature('Xero integration', 'Platform', 'Payroll synchronisation after a Xero application and credentials are supplied.', 'bi-arrow-repeat', false, false, ['integrations', 'payroll'], false, 'Provider credentials required'),
            'ai_receipts' => self::feature('AI receipt extraction', 'Finance', 'Receipt field extraction after a processor and data-handling terms are approved.', 'bi-stars', false, false, ['integrations', 'expenses'], false, 'Provider approval and credentials required'),
        ];
    }

    public static function catalog(): array
    {
        $states = self::states();
        $catalog = [];
        foreach (self::definitions() as $key => $definition) {
            $definition['key'] = $key;
            $definition['enabled'] = $definition['available'] && ($definition['locked'] || ($states[$key] ?? $definition['default']));
            $catalog[$key] = $definition;
        }
        return $catalog;
    }

    public static function enabled(string $key): bool
    {
        $feature = self::catalog()[$key] ?? null;
        return $feature !== null && $feature['enabled'];
    }

    public static function save(array $selected): array
    {
        $definitions = self::definitions();
        $current = self::states();
        $selected = array_fill_keys(array_map('strval', array_filter($selected, 'is_scalar')), true);
        $desired = $current;

        foreach ($definitions as $key => $definition) {
            if ($definition['locked']) {
                $desired[$key] = true;
            } elseif ($definition['available']) {
                $desired[$key] = isset($selected[$key]);
            }
        }

        foreach ($definitions as $key => $definition) {
            if (empty($desired[$key]) || !$definition['available']) {
                continue;
            }
            foreach ($definition['depends'] as $dependency) {
                if (empty($desired[$dependency])) {
                    throw new DomainException($definition['label'] . ' requires ' . $definitions[$dependency]['label'] . '.');
                }
            }
        }

        $changes = [];
        Database::transaction(function () use ($definitions, $current, $desired, &$changes): void {
            foreach ($definitions as $key => $definition) {
                if (!$definition['available'] || $definition['locked']) {
                    continue;
                }
                $enabled = !empty($desired[$key]);
                if (($current[$key] ?? $definition['default']) !== $enabled) {
                    $changes[$key] = $enabled;
                }
                Database::query(
                    'INSERT INTO feature_settings (feature_key, enabled, updated_by, created_at, updated_at)
                     VALUES (?, ?, ?, NOW(), NOW())
                     ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), updated_by = VALUES(updated_by), updated_at = NOW()',
                    [$key, $enabled ? 1 : 0, Auth::user()['id'] ?? null]
                );
            }
        });

        self::reset();
        return $changes;
    }

    public static function reset(): void
    {
        self::$states = null;
    }

    private static function states(): array
    {
        if (self::$states !== null) {
            return self::$states;
        }

        $states = [];
        foreach (self::definitions() as $key => $definition) {
            $states[$key] = $definition['default'];
        }
        try {
            foreach (Database::fetchAll('SELECT feature_key, enabled FROM feature_settings') as $row) {
                if (array_key_exists($row['feature_key'], $states)) {
                    $states[$row['feature_key']] = (bool) $row['enabled'];
                }
            }
        } catch (Throwable) {
            foreach (self::definitions() as $key => $definition) {
                $states[$key] = $definition['locked'];
            }
        }

        return self::$states = $states;
    }

    private static function feature(
        string $label,
        string $group,
        string $description,
        string $icon,
        bool $available,
        bool $locked = false,
        array $depends = [],
        bool $default = true,
        ?string $note = null
    ): array {
        return compact('label', 'group', 'description', 'icon', 'available', 'locked', 'depends', 'default', 'note');
    }
}
