<?php
/**
 * Rule-based AI ingredient suggestion from Vietnamese menu text.
 * Matches dish keywords → ingredient list, then cross-references with
 * actual ingredients in the DB so suggestions are always actionable.
 */
require_once 'config.php';
require_once 'auth.php';

require_role(['kitchen_staff', 'admin']);

$input    = json_decode(file_get_contents('php://input'), true);
$menuDate = trim($input['menu_date'] ?? '');
$mealType = trim($input['meal_type'] ?? '');  // lunch | dinner | '' = both

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $menuDate)) {
    echo json_encode(['status' => 'error', 'message' => 'Ngày không hợp lệ']);
    exit;
}

// ── 1. Fetch menu text for the date ─────────────────────────────────────────
try {
    $menuStmt = $conn->prepare(
        "SELECT lunch, dinner FROM daily_menu WHERE menu_date = ? LIMIT 1"
    );
    $menuStmt->execute([$menuDate]);
    $menuRow = $menuStmt->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => 'Không đọc được thực đơn: ' . $e->getMessage()]);
    exit;
}

if (!$menuRow) {
    echo json_encode(['status' => 'error', 'message' => 'Chưa có thực đơn cho ngày ' . $menuDate]);
    exit;
}

$lunchText  = strtolower($menuRow['lunch']  ?? '');
$dinnerText = strtolower($menuRow['dinner'] ?? '');

// ── 2. Rule table: keyword → [ingredient_name_pattern, qty_per_portion_kg] ──
// qty_per_portion = kg hoặc lít cho 1 suất. Được nhân với số suất ở frontend.
// Pattern khớp với tên nguyên liệu trong DB (LIKE %pattern%).
$RULES = [
    // Thịt
    ['keywords' => ['gà', 'ga'],                    'ingredient' => 'gà',          'qty' => 0.15, 'unit' => 'kg'],
    ['keywords' => ['thịt lợn', 'thit lon', 'thịt heo', 'thit heo', 'ba chỉ', 'ba chi', 'nạc vai', 'nac vai'],
                                                     'ingredient' => 'thịt lợn',    'qty' => 0.15, 'unit' => 'kg'],
    ['keywords' => ['bò', 'bo', 'thịt bò', 'thit bo'],
                                                     'ingredient' => 'thịt bò',     'qty' => 0.15, 'unit' => 'kg'],
    ['keywords' => ['tôm', 'tom'],                   'ingredient' => 'tôm',         'qty' => 0.12, 'unit' => 'kg'],
    ['keywords' => ['cá', 'ca '],                    'ingredient' => 'cá',          'qty' => 0.15, 'unit' => 'kg'],
    ['keywords' => ['mực', 'muc'],                   'ingredient' => 'mực',         'qty' => 0.12, 'unit' => 'kg'],
    ['keywords' => ['cua', 'ghẹ', 'ghe'],            'ingredient' => 'cua',         'qty' => 0.15, 'unit' => 'kg'],
    ['keywords' => ['trứng', 'trung'],               'ingredient' => 'trứng',       'qty' => 0.10, 'unit' => 'kg'],
    ['keywords' => ['đậu hũ', 'dau hu', 'đậu phụ', 'dau phu', 'tofu'],
                                                     'ingredient' => 'đậu hũ',      'qty' => 0.10, 'unit' => 'kg'],
    ['keywords' => ['xúc xích', 'xuc xich'],        'ingredient' => 'xúc xích',    'qty' => 0.08, 'unit' => 'kg'],
    ['keywords' => ['chả giò', 'cha gio', 'nem'],   'ingredient' => 'chả giò',     'qty' => 0.08, 'unit' => 'kg'],

    // Rau củ
    ['keywords' => ['rau muống', 'rau muong'],       'ingredient' => 'rau muống',   'qty' => 0.10, 'unit' => 'kg'],
    ['keywords' => ['rau cải', 'rau cai', 'cải ngọt','cai ngot'],
                                                     'ingredient' => 'rau cải',     'qty' => 0.10, 'unit' => 'kg'],
    ['keywords' => ['cải thảo', 'cai thao'],         'ingredient' => 'cải thảo',    'qty' => 0.10, 'unit' => 'kg'],
    ['keywords' => ['bắp cải', 'bap cai'],           'ingredient' => 'bắp cải',     'qty' => 0.10, 'unit' => 'kg'],
    ['keywords' => ['xà lách', 'xa lach'],           'ingredient' => 'xà lách',     'qty' => 0.05, 'unit' => 'kg'],
    ['keywords' => ['cà rốt', 'ca rot'],             'ingredient' => 'cà rốt',      'qty' => 0.05, 'unit' => 'kg'],
    ['keywords' => ['cà chua', 'ca chua'],           'ingredient' => 'cà chua',     'qty' => 0.05, 'unit' => 'kg'],
    ['keywords' => ['khoai tây', 'khoai tay'],       'ingredient' => 'khoai tây',   'qty' => 0.10, 'unit' => 'kg'],
    ['keywords' => ['khoai lang', 'khoai lan'],      'ingredient' => 'khoai lang',  'qty' => 0.10, 'unit' => 'kg'],
    ['keywords' => ['bí đỏ', 'bi do', 'bí ngô'],    'ingredient' => 'bí đỏ',       'qty' => 0.10, 'unit' => 'kg'],
    ['keywords' => ['bắp', 'bap', 'ngô', 'ngo'],    'ingredient' => 'bắp ngô',     'qty' => 0.10, 'unit' => 'kg'],
    ['keywords' => ['đậu que', 'dau que'],           'ingredient' => 'đậu que',     'qty' => 0.08, 'unit' => 'kg'],
    ['keywords' => ['đậu bắp', 'dau bap'],          'ingredient' => 'đậu bắp',     'qty' => 0.08, 'unit' => 'kg'],
    ['keywords' => ['mướp', 'muop'],                 'ingredient' => 'mướp',        'qty' => 0.10, 'unit' => 'kg'],
    ['keywords' => ['khổ qua', 'kho qua', 'mướp đắng'],
                                                     'ingredient' => 'khổ qua',     'qty' => 0.10, 'unit' => 'kg'],
    ['keywords' => ['nấm', 'nam '],                  'ingredient' => 'nấm',         'qty' => 0.05, 'unit' => 'kg'],
    ['keywords' => ['giá đỗ', 'gia do', 'giá bean'],
                                                     'ingredient' => 'giá đỗ',      'qty' => 0.06, 'unit' => 'kg'],

    // Gia vị / hương liệu
    ['keywords' => ['hành', 'hanh'],                 'ingredient' => 'hành',        'qty' => 0.02, 'unit' => 'kg'],
    ['keywords' => ['tỏi', 'toi'],                   'ingredient' => 'tỏi',         'qty' => 0.01, 'unit' => 'kg'],
    ['keywords' => ['ớt', 'ot '],                    'ingredient' => 'ớt',          'qty' => 0.01, 'unit' => 'kg'],
    ['keywords' => ['sả', 'sa '],                    'ingredient' => 'sả',          'qty' => 0.02, 'unit' => 'kg'],
    ['keywords' => ['gừng', 'gung'],                 'ingredient' => 'gừng',        'qty' => 0.01, 'unit' => 'kg'],
    ['keywords' => ['riềng', 'rieng'],               'ingredient' => 'riềng',       'qty' => 0.01, 'unit' => 'kg'],
    ['keywords' => ['nghệ', 'nghe'],                 'ingredient' => 'nghệ',        'qty' => 0.005,'unit' => 'kg'],
    ['keywords' => ['tiêu', 'tieu'],                 'ingredient' => 'tiêu',        'qty' => 0.003,'unit' => 'kg'],

    // Tinh bột / đồ khô
    ['keywords' => ['gạo', 'gao', 'cơm', 'com'],    'ingredient' => 'gạo',         'qty' => 0.15, 'unit' => 'kg'],
    ['keywords' => ['bún', 'bun'],                   'ingredient' => 'bún',         'qty' => 0.15, 'unit' => 'kg'],
    ['keywords' => ['mì', 'mi '],                    'ingredient' => 'mì',          'qty' => 0.10, 'unit' => 'kg'],
    ['keywords' => ['bánh mì', 'banh mi'],           'ingredient' => 'bánh mì',     'qty' => 0.10, 'unit' => 'kg'],
    ['keywords' => ['miến', 'mien'],                 'ingredient' => 'miến',        'qty' => 0.08, 'unit' => 'kg'],
    ['keywords' => ['đậu phộng', 'dau phong', 'lạc','lac '],
                                                     'ingredient' => 'đậu phộng',   'qty' => 0.03, 'unit' => 'kg'],
    ['keywords' => ['đậu xanh', 'dau xanh'],        'ingredient' => 'đậu xanh',    'qty' => 0.05, 'unit' => 'kg'],
    ['keywords' => ['đậu đen', 'dau den'],           'ingredient' => 'đậu đen',     'qty' => 0.05, 'unit' => 'kg'],

    // Nước / dầu
    ['keywords' => ['dầu ăn', 'dau an'],             'ingredient' => 'dầu ăn',      'qty' => 0.015,'unit' => 'lít'],
    ['keywords' => ['nước dừa', 'nuoc dua'],         'ingredient' => 'nước dừa',    'qty' => 0.05, 'unit' => 'lít'],
    ['keywords' => ['nước cốt dừa', 'nuoc cot dua'],
                                                     'ingredient' => 'nước cốt dừa','qty' => 0.04, 'unit' => 'lít'],
    ['keywords' => ['nước mắm', 'nuoc mam'],         'ingredient' => 'nước mắm',    'qty' => 0.01, 'unit' => 'lít'],

    // Món đặc trưng
    ['keywords' => ['lẩu', 'lau '],                  'ingredient' => 'rau lẩu',     'qty' => 0.12, 'unit' => 'kg'],
    ['keywords' => ['canh chua', 'canh cua'],        'ingredient' => 'cà chua',     'qty' => 0.06, 'unit' => 'kg'],
    ['keywords' => ['phở', 'pho'],                   'ingredient' => 'bánh phở',    'qty' => 0.15, 'unit' => 'kg'],
    ['keywords' => ['hủ tiếu', 'hu tieu'],           'ingredient' => 'hủ tiếu',     'qty' => 0.15, 'unit' => 'kg'],
];

// ── 3. Fetch all active ingredients from DB ──────────────────────────────────
try {
    $ingStmt = $conn->query(
        "SELECT id, name, unit, stock_qty, per_meal_norm, low_stock_threshold, last_unit_price
         FROM ingredients
         WHERE is_active = 1
         ORDER BY name"
    );
    $dbIngredients = $ingStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => 'Không đọc được danh sách nguyên liệu']);
    exit;
}

// Build lookup: normalized_name → ingredient row
$dbIndex = [];
foreach ($dbIngredients as $ing) {
    $key = strtolower(trim($ing['name']));
    $dbIndex[$key] = $ing;
}

// ── 4. Match rules against menu text ─────────────────────────────────────────
function matchIngredients(string $text, array $rules, array $dbIngredients, array $dbIndex): array
{
    $suggestions = [];
    $seenIngId   = [];

    foreach ($rules as $rule) {
        $matched = false;
        foreach ($rule['keywords'] as $kw) {
            if (strpos($text, $kw) !== false) {
                $matched = true;
                break;
            }
        }
        if (!$matched) continue;

        // Find best DB match for the ingredient pattern
        $pattern = strtolower($rule['ingredient']);
        $bestIng = null;

        // Exact match first
        if (isset($dbIndex[$pattern])) {
            $bestIng = $dbIndex[$pattern];
        } else {
            // Partial match: DB ingredient name contains pattern keyword
            foreach ($dbIngredients as $ing) {
                $ingNameLc = strtolower($ing['name']);
                if (strpos($ingNameLc, $pattern) !== false ||
                    strpos($pattern, $ingNameLc) !== false) {
                    $bestIng = $ing;
                    break;
                }
            }
            // Fallback: any word overlap
            if (!$bestIng) {
                $patternWords = preg_split('/\s+/', $pattern);
                foreach ($dbIngredients as $ing) {
                    $ingNameLc = strtolower($ing['name']);
                    foreach ($patternWords as $pw) {
                        if (strlen($pw) >= 2 && strpos($ingNameLc, $pw) !== false) {
                            $bestIng = $ing;
                            break 2;
                        }
                    }
                }
            }
        }

        if (!$bestIng) continue;
        if (isset($seenIngId[$bestIng['id']])) continue;
        $seenIngId[$bestIng['id']] = true;

        // Prefer per_meal_norm from DB if set, otherwise use rule default
        $qtyPerPortion = floatval($bestIng['per_meal_norm']) > 0
            ? floatval($bestIng['per_meal_norm'])
            : $rule['qty'];

        $suggestions[] = [
            'ingredient_id'    => (int)$bestIng['id'],
            'name'             => $bestIng['name'],
            'unit'             => $bestIng['unit'] ?: $rule['unit'],
            'qty_per_portion'  => $qtyPerPortion,
            'current_stock'    => floatval($bestIng['stock_qty']),
            'low_stock_threshold' => floatval($bestIng['low_stock_threshold']),
            'last_unit_price'  => floatval($bestIng['last_unit_price']),
            'matched_by'       => $rule['ingredient'],
        ];
    }

    return $suggestions;
}

$results = [];

$doLunch  = ($mealType === '' || $mealType === 'lunch');
$doDinner = ($mealType === '' || $mealType === 'dinner');

if ($doLunch && $lunchText !== '') {
    $sugg = matchIngredients($lunchText, $RULES, $dbIngredients, $dbIndex);
    if ($sugg) {
        $results['lunch'] = $sugg;
    }
}
if ($doDinner && $dinnerText !== '') {
    $sugg = matchIngredients($dinnerText, $RULES, $dbIngredients, $dbIndex);
    if ($sugg) {
        $results['dinner'] = $sugg;
    }
}

if (empty($results)) {
    echo json_encode([
        'status'  => 'warning',
        'message' => 'Không nhận diện được nguyên liệu từ thực đơn. Hãy nhập tay.',
        'data'    => [],
        'menu'    => ['lunch' => $menuRow['lunch'], 'dinner' => $menuRow['dinner']],
    ]);
    exit;
}

echo json_encode([
    'status'  => 'success',
    'message' => 'Gợi ý nguyên liệu từ thực đơn ngày ' . $menuDate,
    'data'    => $results,
    'menu'    => ['lunch' => $menuRow['lunch'], 'dinner' => $menuRow['dinner']],
], JSON_UNESCAPED_UNICODE);
?>
