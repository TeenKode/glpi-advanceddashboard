<?php
use GlpiPlugin\Advanceddashboard\Access;
use GlpiPlugin\Advanceddashboard\ReportingConnection;
use GlpiPlugin\Advanceddashboard\DashboardTemplates;
use GlpiPlugin\Advanceddashboard\PortableDashboard;
use GlpiPlugin\Advanceddashboard\Dashboard;
use Symfony\Component\HttpFoundation\Response;

if (!Access::edit()) {
    throw new Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
}
$t = static fn(string $s): string => __($s, 'advanceddashboard');
$h = static fn(string $s): string => htmlescape($s);
$message = '';
$success = false;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!Access::csrfValid(is_string($_POST['advdash_csrf'] ?? null) ? $_POST['advdash_csrf'] : null)) {
        throw new Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
    }
    try {
        $action = $_POST['action'] ?? '';
        if ($action === 'test' || $action === 'save') {
            $input = [];
            foreach (['socket','database','username','password','tables'] as $field) {
                if (!is_string($_POST[$field] ?? null)) { throw new RuntimeException($t('Invalid reporting configuration.')); }
                $input[$field] = $field === 'password' ? $_POST[$field] : trim($_POST[$field]);
            }
            $input['tables'] = preg_split('/[\s,]+/', $input['tables'], -1, PREG_SPLIT_NO_EMPTY);
            ReportingConnection::configure($input, $action === 'save');
            $message = $t($action === 'save' ? 'Settings saved.' : 'Connection and permissions verified.');
        } elseif ($action === 'template') {
            $id = DashboardTemplates::create(is_string($_POST['template'] ?? null) ? $_POST['template'] : '');
            return new Symfony\Component\HttpFoundation\RedirectResponse(Dashboard::getViewURL($id),303);
        } elseif ($action === 'import') {
            $json = $_POST['definition'] ?? null;
            if (!is_string($json)) { throw new RuntimeException($t('Invalid dashboard JSON.')); }
            $id = PortableDashboard::import($json);
            return new Symfony\Component\HttpFoundation\RedirectResponse(Dashboard::getFormURLWithID($id),303);
        } elseif ($action === 'export') {
            $rawId = $_POST['dashboard_id'] ?? '';
            if (!is_string($rawId) || !ctype_digit($rawId)) { throw new RuntimeException($t('Invalid dashboard JSON.')); }
            $json = PortableDashboard::export((int) $rawId);
            return new Response($json,200,['Content-Type'=>'application/json; charset=UTF-8',
                'Content-Disposition'=>'attachment; filename="advdash-dashboard.json"','Cache-Control'=>'no-store']);
        } else {
            throw new RuntimeException($t('Unknown action.'));
        }
        $success = true;
    } catch (RuntimeException $e) {
        $message = $e->getMessage();
    } catch (Throwable $e) {
        $message = $t('An unexpected error occurred.');
    }
}
$c = ReportingConnection::settings();
$connected = false;
try { ReportingConnection::connection(); $connected = true; } catch (Throwable) {}
Html::header($t('Dashboard setup'), $_SERVER['PHP_SELF'], 'tools', Dashboard::class);
echo '<div class="container-xl"><h2>'.$h($t('Dashboard setup')).'</h2>';
if ($message !== '') {
    echo '<div id="advdash-manage-result" class="alert alert-'.($success?'success':'danger').'">'.$h($message).'</div>';
}
echo '<div class="card p-3 mb-3"><h3>'.$h($t('Reporting connection')).'</h3><p>'
    .$h($t('Create the restricted database account first. Use column-level SELECT grants for direct access, or approved legacy views. Never use the main GLPI database account.')).'</p>'
    .'<p id="advdash-connection-status">'.($connected?$h($t('Connection and permissions verified.')):$h($t('Reporting connection is not configured or invalid.'))).'</p>';
echo '<form method="post" action="manage.php" autocomplete="off">'.Access::csrfField();
foreach (['socket'=>'Unix socket','database'=>'Reporting database','username'=>'Database username','password'=>'Database password','tables'=>'Approved tables or views (comma separated)'] as $key=>$label) {
    $value = $key === 'password' ? '' : ($key === 'tables' ? implode(', ', $c[$key]) : $c[$key]);
    echo '<label class="form-label mt-2" for="advdash-'.$key.'">'.$h($t($label)).'</label><input class="form-control" id="advdash-'.$key.'" name="'.$key.'" type="'.($key==='password'?'password':'text').'" value="'.$h($value).'" '.($key==='password'?'autocomplete="new-password"':'required').'>';
}
echo '<p class="form-text">'.$h($t('Leave the password blank to keep it for an unchanged connection.')).'</p>';
echo '<button class="btn btn-secondary me-2" name="action" value="test">'.$h($t('Test connection')).'</button><button class="btn btn-primary" name="action" value="save">'.$h($t('Save settings')).'</button>';
Html::closeForm();
echo '</div><div class="card p-3 mb-3"><h3>'.$h($t('Dashboard templates')).'</h3><p>'.$h($t('Templates create a new dashboard. Required table or view grants must exist first.')).'</p>';
foreach (DashboardTemplates::catalog() as $key=>$template) {
    $ready = $connected && !array_diff($template['views'], $c['tables']);
    echo '<form method="post" action="manage.php" class="mb-3">'.Access::csrfField().'<input type="hidden" name="template" value="'.$h($key).'"><strong>'.$h($template['name']).'</strong><div class="text-secondary">'.$h(implode(', ', $template['views'])).'</div><button class="btn btn-sm btn-primary" name="action" value="template" '.($ready?'':'disabled').'>'.$h($t('Create dashboard')).'</button>';
    Html::closeForm();
}
echo '</div><div class="card p-3 mb-3"><h3>'.$h($t('Import dashboard')).'</h3><p>'.$h($t('Paste a trusted JSON definition. Import creates a copy and never overwrites existing dashboards. Review imported SQL before opening the dashboard.')).'</p>';
echo '<form method="post" action="manage.php">'.Access::csrfField().'<textarea class="form-control font-monospace" name="definition" rows="8" maxlength="262144" required></textarea><button class="btn btn-primary mt-2" name="action" value="import" '.($connected?'':'disabled').'>'.$h($t('Import dashboard')).'</button>';
Html::closeForm();
echo '</div><div class="card p-3 mb-3"><h3>'.$h($t('Export dashboard')).'</h3><p>'.$h($t('The JSON includes SQL definitions, not passwords or query results.')).'</p>';
echo '<form method="post" action="manage.php">'.Access::csrfField();
Dropdown::showFromArray('dashboard_id', Dashboard::getList(), ['width'=>'100%']);
echo '<button class="btn btn-secondary mt-2" name="action" value="export">'.$h($t('Export dashboard')).'</button>';
Html::closeForm();
echo '</div></div>';
Html::footer();
