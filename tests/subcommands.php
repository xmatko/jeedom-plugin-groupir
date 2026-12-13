<?php
// Exécution : php tests/subcommands.php (sans installation Jeedom).
if (PHP_SAPI !== 'cli') {
  http_response_code(403);
  exit;
}

// Reproduit les chemins attendus par le plugin, avec un core Jeedom simulé.
$root = sys_get_temp_dir() . '/groupir-test-' . bin2hex(random_bytes(8));
mkdir($root . '/plugins/groupir/core/class', 0777, true);
mkdir($root . '/core/php', 0777, true);
register_shutdown_function(function () use ($root) {
  @unlink($root . '/plugins/groupir/core/class/groupir.class.php');
  @unlink($root . '/core/php/core.inc.php');
  foreach (array('/plugins/groupir/core/class', '/plugins/groupir/core', '/plugins/groupir', '/plugins', '/core/php', '/core', '') as $dir) {
    @rmdir($root . $dir);
  }
});
copy(__DIR__ . '/../core/class/groupir.class.php', $root . '/plugins/groupir/core/class/groupir.class.php');
copy(__DIR__ . '/fixtures/core.inc.php', $root . '/core/php/core.inc.php');
require $root . '/plugins/groupir/core/class/groupir.class.php';

function expectSame($actual, $expected, $message) {
  if ($actual !== $expected) {
    throw new Exception($message . ': ' . var_export($actual, true) . ' !== ' . var_export($expected, true));
  }
}
function callPrivate($object, $method) {
  $method = new ReflectionMethod($object, $method);
  $method->setAccessible(true);
  return $method->invoke($object);
}

$group = new groupir(99);
$device1 = new eqLogic(10);
$device2 = new eqLogic(11);
$info1 = new cmd(101, $device1, 'info', 'numeric', 10); $info1->unit = '°C';
$info2 = new cmd(102, $device2, 'info', 'numeric', 25); $info2->unit = '°F';
$color = new cmd(103, $device1, 'info', 'string', '#123456'); $color->generic = 'LIGHT_COLOR';
$linkedColor = new cmd(104, $device1, 'info', 'string', '#abcdef');
new cmd(201, $device1, 'action');
new cmd(202, $device1, 'action', 'slider');
new cmd(203, $device1, 'action', 'color', 104);
$scenario = new scenario(30);
$info = array('id' => 'info1', 'type' => 'info', 'name' => 'Info', 'subType' => 'numeric', 'aggregate' => 'avg', 'members' => array(
  array('eqLogic_id' => 10, 'info_id' => 101, 'operator' => '==', 'value' => '10', 'enabled' => 0),
  array('eqLogic_id' => 11, 'info_id' => 102, 'operator' => '==', 'value' => '25'),
  array('type' => 'scenario', 'scenario_id' => 30, 'scenarioState' => 'active', 'enabled' => 0),
));
$action = array('id' => 'action1', 'type' => 'action', 'name' => 'Action', 'members' => array(
  array('eqLogic_id' => 10, 'actions' => array(
    array('action_id' => 201), array('action_id' => 202, 'actionValue' => '42', 'enabled' => 0), array('action_id' => 203, 'actionValue' => '#123456', 'enabled' => 1),
  )),
  array('type' => 'scenario', 'scenario_id' => 30, 'scenarioAction' => 'start', 'enabled' => 0),
));
$group->setConfiguration('commands', array($info, $action));
$group->preSave();
$commands = $group->getGroupCommands();
expectSame(array_column($commands[0]['members'], 'enabled'), array(0, 1, 0), 'info/scenario normalization');
expectSame(array_column($commands[1]['members'][0]['actions'], 'enabled'), array(1, 0, 1), 'action normalization');
expectSame($commands[1]['members'][1]['enabled'], 0, 'disabled action scenario persisted');
expectSame($group->stateMatchCount($commands[0]), array(1, 1, array(25.0), array()), 'disabled info/scenario excluded');
expectSame($info1->reads, 0, 'disabled info not read');
expectSame($scenario->stateReads, 0, 'disabled scenario not read');
expectSame(callPrivate($group, 'hasScenarioInfo'), false, 'disabled scenario does not need polling');
$commands[0]['staleCheck'] = 1;
$group->setConfiguration('commands', $commands);
expectSame(callPrivate($group, 'hasStaleCheck'), true, 'active info needs freshness polling');
expectSame($group->runGroupAction('action1'), true, 'group action executed');
expectSame(array_column(cmd::$executed, 0), array(201, 203), 'only enabled actions run in order');
expectSame(scenario::$launched, array(), 'disabled scenario not launched');
expectSame(array_column(groupir::memberActions(array('action_id' => 201)), 'action_id'), array(201), 'legacy action enabled by default');
expectSame(groupir::memberActions(array('action_id' => 201, 'enabled' => 0)), array(), 'legacy disabled action excluded');
$group->updateListener();
$events = listener::$instance->events; sort($events);
expectSame($events, array(102, 104), 'listener watches active info and linked color');
$commands[1]['members'][0]['actions'][2]['enabled'] = 0;
$group->setConfiguration('commands', $commands);
$group->updateListener();
$events = listener::$instance->events; sort($events);
expectSame($events, array(102, 103), 'disabled color action ignored; generic color remains for enabled device');
$commands[1]['members'][0]['actions'][0]['enabled'] = 0;
$group->setConfiguration('commands', $commands);
$group->updateListener();
expectSame(listener::$instance->events, array(102), 'all disabled device actions remove its color listener');
$commands[0]['members'][1]['enabled'] = 0;
$group->setConfiguration('commands', $commands);
expectSame($group->stateMatchCount($commands[0]), array(0, 0, array(), array()), 'all info disabled');
expectSame(callPrivate($group, 'hasStaleCheck'), false, 'disabled info does not need freshness polling');
expectSame(groupir::commandResult($commands[0], $group->stateMatchCount($commands[0]))['value'], '', 'no usable values gives empty result');
cmd::$executed = array();
$group->runGroupAction('action1');
expectSame(cmd::$executed, array(), 'all actions disabled');
$commands[0]['staleCheck'] = 0;
$commands[0]['members'][0]['enabled'] = 1;
$commands[1]['members'][0]['actions'][1]['enabled'] = 1;
$group->setConfiguration('commands', $commands);
expectSame($group->stateMatchCount($commands[0]), array(1, 1, array(10.0), array()), 'reactivated info is calculated again');
$group->runGroupAction('action1');
expectSame(cmd::$executed, array(array(202, array('slider' => '42'))), 'reactivated action runs with its saved value');
$commands[0]['members'][2]['enabled'] = 1;
$commands[1]['members'][1]['enabled'] = 1;
$group->setConfiguration('commands', $commands);
expectSame(callPrivate($group, 'hasScenarioInfo'), true, 'enabled scenario needs polling');
expectSame(count($group->getLinkedScenarios()['piloted']), 1, 'enabled scenario appears as piloted');
$group->runGroupAction('action1');
expectSame(scenario::$launched, array(30), 'enabled scenario launched');
$bad = $commands; $bad[1]['members'][0]['actions'][0]['action_id'] = 9999; $bad[1]['members'][0]['actions'][0]['enabled'] = 0;
$group->setConfiguration('commands', $bad);
try {
  $group->preSave();
  throw new Exception('disabled invalid action unexpectedly accepted');
} catch (Exception $e) {
  if (strpos($e->getMessage(), 'supprimée') === false) throw $e;
}
$legacy = array('id' => 'legacy', 'type' => 'action', 'name' => 'Legacy', 'members' => array(
  array('eqLogic_id' => 10, 'action_id' => 201, 'actionValue' => ''),
));
$group->setConfiguration('commands', array($legacy));
$group->preSave();
expectSame($group->getGroupCommands()[0]['members'][0]['actions'][0]['enabled'], 1, 'legacy action stays enabled after save');
$group->setConfiguration('commands', array($info, $action));
$group->preSave();
$refresh = new cmd(300, $group, 'action'); $refresh->logical = 'refresh';
$status = new cmd(301, $group, 'info', 'numeric', 10); $status->logical = 'status::info1'; $status->name = 'Info'; $status->order = 1;
$groupAction = new cmd(302, $group, 'action'); $groupAction->logical = 'action::action1'; $groupAction->name = 'Action'; $groupAction->order = 2;
$group->setCache('state', array('counts' => array('info1' => array(2, 2, array(10.0, 25.0), array())), 'colors' => array()));
$group->postSave();
expectSame($status->unit, '°F', 'automatic unit from enabled info');
expectSame($status->value, 25.0, 'saved state recalculated');
expectSame(count(event::$events), 1, 'existing widgets notified after saving changed state');
expectSame(event::$events[0][0], 'groupir::update', 'widget event type');
expectSame(event::$events[0][1]['infos'][0]['count'], '1', 'widget count excludes disabled info');
echo "Subcommand tests: OK\n";
