<?php
// api/index.php — Simple PHP router for STILVA
declare(strict_types=1);
session_start();

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri = $_SERVER['REQUEST_URI'] ?? '/';
$uri = strtok($uri, '?'); // strip query

// When project is deployed to subdir like /api/index.php, normalize:
$prefix = '/api';
if (str_starts_with($uri, $prefix)) {
  $path = substr($uri, strlen($prefix));
} else {
  $path = $uri;
}

$storage = __DIR__ . '/../storage';
$usersFile = $storage . '/users.json';
$productsFile = $storage . '/products.json';
$ordersFile = $storage . '/orders.json';

function readJsonFile(string $file) {
  if (!file_exists($file)) return [];
  $txt = file_get_contents($file);
  $data = json_decode($txt, true);
  return is_array($data) ? $data : [];
}
function writeJsonFile(string $file, $data) {
  $tmp = $file . '.tmp';
  file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
  rename($tmp, $file);
}
function requireAuth() {
  if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['error'=>'unauthorized']);
    exit;
  }
}
function parseJsonBody() {
  $raw = file_get_contents('php://input');
  $data = json_decode($raw, true);
  return is_array($data) ? $data : [];
}

function nextId(array $items): int {
  $max = 0;
  foreach ($items as $it) {
    $id = intval($it['id'] ?? 0);
    if ($id > $max) $max = $id;
  }
  return $max + 1;
}

// Routes
if ($path === '/auth/login' && $method === 'POST') {
  $body = parseJsonBody();
  $username = trim(strval($body['username'] ?? ''));
  $password = strval($body['password'] ?? '');

  $users = readJsonFile($GLOBALS['usersFile']);
  foreach ($users as $u) {
    if (($u['username'] ?? '') === $username) {
      $hash = $u['password_hash'] ?? '';
      if ($hash && password_verify($password, $hash)) {
        $_SESSION['user'] = ['id'=>$u['id'] ?? 0, 'username'=>$username];
        echo json_encode(['ok'=>true]);
        return;
      }
    }
  }
  http_response_code(401);
  echo json_encode(['error'=>'bad']);
  return;
}

if ($path === '/auth/logout' && $method === 'POST') {
  $_SESSION = [];
  session_destroy();
  echo json_encode(['ok'=>true]);
  return;
}

if ($path === '/auth/whoami' && $method === 'GET') {
  echo json_encode(['user'=>$_SESSION['user'] ?? null]);
  return;
}

// Products
if ($path === '/products' && $method === 'GET') {
  $items = readJsonFile($GLOBALS['productsFile']);
  echo json_encode($items, JSON_UNESCAPED_UNICODE);
  return;
}

if ($path === '/products' && $method === 'POST') {
  requireAuth();
  $items = readJsonFile($GLOBALS['productsFile']);
  $b = parseJsonBody();

  $item = [
    'id' => nextId($items),
    'name' => strval($b['name'] ?? ''),
    'price' => intval($b['price'] ?? 0),
    'published' => boolval($b['published'] ?? false),
    'image_url' => strval($b['image_url'] ?? ''),
    'shelves' => intval($b['shelves'] ?? 0),
    'description' => strval($b['description'] ?? ''),
    'material' => strval($b['material'] ?? ''),
    'build_type' => strval($b['build_type'] ?? ''),
    'perforated' => strval($b['perforated'] ?? ''),
    'shelf_thickness' => strval($b['shelf_thickness'] ?? ''),
    'construction' => strval($b['construction'] ?? ''),
    'perforation' => strval($b['perforation'] ?? ''),
    'stock_qty' => intval($b['stock_qty'] ?? 0),
    'lead_time_days' => intval($b['lead_time_days'] ?? 0),
    'created_at' => date('c')
  ];
  $items[] = $item;
  writeJsonFile($GLOBALS['productsFile'], $items);
  echo json_encode($item, JSON_UNESCAPED_UNICODE);
  return;
}

if (preg_match('#^/products/(\d+)$#', $path, $m)) {
  $id = intval($m[1]);
  if ($method === 'PUT') {
    requireAuth();
    $items = readJsonFile($GLOBALS['productsFile']);
    $b = parseJsonBody();
    $found = false;
    foreach ($items as &$it) {
      if (intval($it['id']) === $id) {
        foreach (['name','price','published','image_url','shelves','description','material','build_type','perforated','shelf_thickness','construction','perforation','stock_qty','lead_time_days'] as $k) {
          if (array_key_exists($k, $b)) $it[$k] = $b[$k];
        }
        $found = true;
        break;
      }
    }
    if (!$found) { http_response_code(404); echo json_encode(['error'=>'nf']); return; }
    writeJsonFile($GLOBALS['productsFile'], $items);
    echo json_encode(['ok'=>true]);
    return;
  }
  if ($method === 'DELETE') {
    requireAuth();
    $items = readJsonFile($GLOBALS['productsFile']);
    $items = array_values(array_filter($items, fn($x)=> intval($x['id']??0) !== $id));
    writeJsonFile($GLOBALS['productsFile'], $items);
    echo json_encode(['ok'=>true]);
    return;
  }
}

// Orders
if ($path === '/orders' && $method === 'GET') {
  requireAuth();
  $orders = readJsonFile($GLOBALS['ordersFile']);
  echo json_encode($orders, JSON_UNESCAPED_UNICODE);
  return;
}

if ($path === '/orders' && $method === 'POST') {
  // Create order from public form
  $orders = readJsonFile($GLOBALS['ordersFile']);
  $b = parseJsonBody();
  $order = [
    'id' => nextId($orders),
    'client_name' => strval($b['client_name'] ?? ''),
    'phone' => strval($b['phone'] ?? ''),
    'email' => strval($b['email'] ?? ''),
    'note' => strval($b['note'] ?? ''),
    'total' => intval($b['total'] ?? 0),
    'status' => $b['status'] ?? 'Новый',
    'cancel_reason' => $b['cancel_reason'] ?? '',
    'created_at' => date('c'),
    'items' => is_array($b['items'] ?? null) ? $b['items'] : []
  ];
  $orders[] = $order;
  writeJsonFile($GLOBALS['ordersFile'], $orders);
  echo json_encode(['ok'=>true, 'id'=>$order['id']]);
  return;
}

if (preg_match('#^/orders/(\d+)$#', $path, $m)) {
  requireAuth();
  $id = intval($m[1]);
  $orders = readJsonFile($GLOBALS['ordersFile']);
  $b = parseJsonBody();
  $found = false;
  foreach ($orders as &$o) {
    if (intval($o['id']) === $id) {
      foreach (['client_name','phone','email','note','total','status','cancel_reason','items'] as $k) {
        if (array_key_exists($k,$b)) $o[$k] = $b[$k];
      }
      $found = true; break;
    }
  }
  if (!$found) { http_response_code(404); echo json_encode(['error'=>'nf']); return; }
  writeJsonFile($GLOBALS['ordersFile'], $orders);
  echo json_encode(['ok'=>true]);
  return;
}

// Fallback
http_response_code(404);
echo json_encode(['error'=>'not_found','path'=>$path,'method'=>$method]);
