<?php

require_once __DIR__ . '/../Models/auth.php';
require_once __DIR__ . '/../Services/Observability.php';

$admin = requireAdmin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrf($_POST['csrf'] ?? null)) {
    http_response_code(403);
    exit('Invalid request.');
}

function observabilityFlash(string $message, bool $error = false): never
{
    startSession();
    $_SESSION['admin_flash'] = ['message' => $message, 'error' => $error];
    redirect('admin.php#observability');
}

$db = getDB();
$action = (string) ($_POST['action'] ?? '');

try {
    if ($action === 'save_rule') {
        $id = max(0, (int) ($_POST['rule_id'] ?? 0));
        $name = trim((string) ($_POST['name'] ?? ''));
        $metric = (string) ($_POST['metric_key'] ?? '');
        $threshold = (float) ($_POST['threshold'] ?? 0);
        $window = max(1, min(1440, (int) ($_POST['window_minutes'] ?? 5)));
        $severity = (string) ($_POST['severity'] ?? 'warning');
        if ($name === '' || strlen($name) > 120 || !in_array($metric, ['error_rate', 'avg_latency_ms', 'rate_limited'], true) || $threshold < 0 || !in_array($severity, ['info', 'warning', 'critical'], true)) {
            throw new RuntimeException('Enter a valid alert rule.');
        }
        if ($id > 0) {
            $q = $db->prepare('UPDATE observability_alert_rules SET name = ?, metric_key = ?, threshold = ?, window_minutes = ?, severity = ? WHERE id = ?');
            $q->execute([$name, $metric, $threshold, $window, $severity, $id]);
        } else {
            $q = $db->prepare('INSERT INTO observability_alert_rules (name, metric_key, threshold, window_minutes, severity, created_by) VALUES (?, ?, ?, ?, ?, ?)');
            $q->execute([$name, $metric, $threshold, $window, $severity, $admin['id']]);
        }
        observabilityFlash('Alert rule saved.');
    }

    if ($action === 'toggle_rule') {
        $id = max(0, (int) ($_POST['rule_id'] ?? 0));
        $db->prepare('UPDATE observability_alert_rules SET enabled = IF(enabled = 1, 0, 1) WHERE id = ?')->execute([$id]);
        observabilityFlash('Alert rule updated.');
    }

    if (in_array($action, ['ack_alert', 'resolve_alert'], true)) {
        $id = max(0, (int) ($_POST['alert_id'] ?? 0));
        $status = $action === 'ack_alert' ? 'acknowledged' : 'resolved';
        $db->prepare('UPDATE observability_alerts SET status = ?, acknowledged_at = IF(? = "acknowledged", NOW(), acknowledged_at), resolved_at = IF(? = "resolved", NOW(), resolved_at) WHERE id = ?')->execute([$status, $status, $status, $id]);
        if ($status === 'resolved') $db->prepare('UPDATE observability_incidents SET status = "resolved", resolved_at = NOW() WHERE alert_id = ? AND status <> "resolved"')->execute([$id]);
        observabilityFlash('Alert updated.');
    }

    if ($action === 'update_incident') {
        $id = max(0, (int) ($_POST['incident_id'] ?? 0));
        $status = (string) ($_POST['status'] ?? 'investigating');
        $rootCause = trim((string) ($_POST['root_cause'] ?? ''));
        if (!in_array($status, ['open', 'investigating', 'resolved'], true) || strlen($rootCause) > 5000) throw new RuntimeException('Invalid incident update.');
        $db->prepare('UPDATE observability_incidents SET status = ?, root_cause = ?, owner_id = ?, resolved_at = IF(? = "resolved", NOW(), NULL) WHERE id = ?')->execute([$status, $rootCause !== '' ? $rootCause : null, $admin['id'], $status, $id]);
        observabilityFlash('Incident updated.');
    }

    if ($action === 'save_retention') {
        $days = max(1, min(3650, (int) ($_POST['retention_days'] ?? 30)));
        $db->prepare('INSERT INTO observability_settings (id, retention_days, updated_by) VALUES (1, ?, ?) ON DUPLICATE KEY UPDATE retention_days = VALUES(retention_days), updated_by = VALUES(updated_by)')->execute([$days, $admin['id']]);
        \SocialClub\Services\Observability::prune();
        observabilityFlash('Retention updated and old telemetry pruned.');
    }

    observabilityFlash('Unknown observability action.', true);
} catch (Throwable $error) {
    observabilityFlash($error instanceof RuntimeException ? $error->getMessage() : 'The observability action could not be completed.', true);
}
