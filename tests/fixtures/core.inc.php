<?php
// Doubles minimaux de Jeedom, utilisés uniquement par le test CLI.
if (PHP_SAPI !== 'cli') {
  http_response_code(403);
  exit;
}
function __($text, $file) { return $text; }
class eqLogic {
  public static $objects = array();
  public $id, $configuration = array(), $cache = array(), $commands = array();
  public function __construct($id = null) { $this->id = $id; if ($id !== null) self::$objects[$id] = $this; }
  public static function byId($id) { return self::$objects[$id] ?? null; }
  public function getId() { return $this->id; }
  public function getName() { return 'eq' . $this->id; }
  public function getHumanName() { return $this->getName(); }
  public function getIsEnable() { return 1; }
  public function getConfiguration($key, $default = null) { return $this->configuration[$key] ?? $default; }
  public function setConfiguration($key, $value) { $this->configuration[$key] = $value; }
  public function getCache($key, $default = null) { return $this->cache[$key] ?? $default; }
  public function setCache($key, $value) { $this->cache[$key] = $value; }
  public function getCmd($type = null, $logical = null) {
    $items = array_values(array_filter($this->commands, function ($cmd) use ($type, $logical) {
      return ($type === null || $cmd->getType() === $type) && ($logical === null || $cmd->getLogicalId() === $logical);
    }));
    return $logical === null ? $items : ($items[0] ?? null);
  }
  public function checkAndUpdateCmd($logical, $value) { $cmd = $this->getCmd('info', $logical); if ($cmd) $cmd->value = $value; }
}
class cmd {
  public static $objects = array(), $executed = array();
  public $id, $eq, $type, $subType, $value, $unit = '', $generic = '', $logical = '', $name = '', $order = 0, $conf = array(), $reads = 0;
  public function __construct($id = null, $eq = null, $type = null, $subType = 'other', $value = null) {
    $this->id = $id; $this->eq = $eq; $this->type = $type; $this->subType = $subType; $this->value = $value;
    if ($id !== null) self::$objects[$id] = $this;
    if ($eq !== null) $eq->commands[] = $this;
  }
  public static function byId($id) { return self::$objects[$id] ?? null; }
  public static function cmdToValue($value) { return $value; }
  public function getId() { return $this->id; }
  public function getType() { return $this->type; }
  public function getSubType() { return $this->subType; }
  public function getEqLogic_id() { return $this->eq ? $this->eq->id : null; }
  public function getEqLogic() { return $this->eq; }
  public function getValue() { return $this->value; }
  public function getGeneric_type() { return $this->generic; }
  public function getUnite() { return $this->unit; }
  public function setUnite($unit) { $this->unit = $unit; }
  public function getConfiguration($key, $default = null) { return $this->conf[$key] ?? $default; }
  public function setConfiguration($key, $value) { $this->conf[$key] = $value; }
  public function getLogicalId() { return $this->logical; }
  public function getName() { return $this->name; }
  public function getHumanName() { return $this->name; }
  public function setName($name) { $this->name = $name; }
  public function getOrder() { return $this->order; }
  public function setOrder($order) { $this->order = $order; }
  public function setSubType($subtype) { $this->subType = $subtype; }
  public function save() {}
  public function execCmd($options = array()) {
    $this->reads++;
    if ($this->type === 'action') self::$executed[] = array($this->id, $options);
    return $this->value;
  }
}
class scenario {
  public static $objects = array(), $launched = array();
  public $id, $stateReads = 0;
  public function __construct($id) { $this->id = $id; self::$objects[$id] = $this; }
  public static function byId($id) { return self::$objects[$id] ?? null; }
  public function getId() { return $this->id; }
  public function getState() { $this->stateReads++; return 'stopped'; }
  public function getIsActive() { return 1; }
  public function getHumanName() { return 'scenario' . $this->id; }
  public function launch($source, $reason) { self::$launched[] = $this->id; }
}
class listener {
  public static $instance;
  public $events = array();
  public static function byClassAndFunction($class, $function, $option) { return self::$instance; }
  public function setClass($class) {}
  public function setFunction($function) {}
  public function setOption($option) {}
  public function emptyEvent() { $this->events = array(); }
  public function addEvent($id) { $this->events[] = (int) $id; }
  public function save() { self::$instance = $this; }
  public function remove() { self::$instance = null; }
}
class event { public static $events = array(); public static function add($type, $payload) { self::$events[] = array($type, $payload); } }
class log { public static function add($class, $level, $message) {} }
