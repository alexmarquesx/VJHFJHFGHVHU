<?php
// index.php - Loja simples em PHP (arquivo único)
// Como usar: coloque este arquivo em uma pasta no seu servidor PHP (ou use: php -S localhost:8000)
// O site usa SQLite (arquivo shop.db) e cria/insere dados automaticamente na primeira execução.

session_start();
// --- Inicializar DB (SQLite) ---
$dbFile = __DIR__ . '/shop.db';
$pdo = new PDO('sqlite:' . $dbFile);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function init_db($pdo){
    $pdo->exec("CREATE TABLE IF NOT EXISTS products (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        title TEXT NOT NULL,
        description TEXT,
        price REAL NOT NULL,
        stock INTEGER NOT NULL,
        image TEXT
    )");

    // Inserir produtos de exemplo se tabela vazia
    $count = $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
    if($count == 0){
        $products = [
            ['Camisa Estilosa','Camisa 100% algodão, várias cores',49.90,10,'https://via.placeholder.com/300x200?text=Camisa'],
            ['Tênis Confort','Tênis para corrida e dia a dia',199.90,5,'https://via.placeholder.com/300x200?text=Tenis'],
            ['Boné Moderno','Boné com ajuste traseiro',39.90,20,'https://via.placeholder.com/300x200?text=Bone'],
        ];
        $stmt = $pdo->prepare('INSERT INTO products (title,description,price,stock,image) VALUES (?,?,?,?,?)');
        foreach($products as $p){ $stmt->execute($p); }
    }
}
init_db($pdo);

// --- Funções de carrinho ---
if(!isset($_SESSION['cart'])) $_SESSION['cart'] = [];

function add_to_cart($product_id, $qty=1){
    $id = (int)$product_id;
    $qty = max(1,(int)$qty);
    if(isset($_SESSION['cart'][$id])){
        $_SESSION['cart'][$id] += $qty;
    } else {
        $_SESSION['cart'][$id] = $qty;
    }
}

function remove_from_cart($product_id){
    $id = (int)$product_id;
    if(isset($_SESSION['cart'][$id])) unset($_SESSION['cart'][$id]);
}

function update_cart($updates){
    foreach($updates as $id => $qty){
        $id = (int)$id; $qty = (int)$qty;
        if($qty <= 0) unset($_SESSION['cart'][$id]);
        else $_SESSION['cart'][$id] = $qty;
    }
}

// --- Rotas / Actions ---
$action = $_REQUEST['action'] ?? '';
if($_SERVER['REQUEST_METHOD'] === 'POST'){
    if($action === 'add'){
        add_to_cart($_POST['product_id'] ?? 0, $_POST['qty'] ?? 1);
        header('Location: ?page=cart'); exit;
    }
    if($action === 'remove'){
        remove_from_cart($_POST['product_id'] ?? 0);
        header('Location: ?page=cart'); exit;
    }
    if($action === 'update'){
        update_cart($_POST['qty'] ?? []);
        header('Location: ?page=cart'); exit;
    }
    if($action === 'checkout'){
        // Simula finalização: reduz estoque e limpa carrinho
        try{
            $pdo->beginTransaction();
            foreach($_SESSION['cart'] as $pid => $qty){
                $stmt = $pdo->prepare('SELECT stock FROM products WHERE id = ?');
                $stmt->execute([$pid]);
                $stock = $stmt->fetchColumn();
                if($stock === false) continue;
                if($stock < $qty){
                    throw new Exception("Estoque insuficiente para o produto #$pid");
                }
                $stmt = $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ?');
                $stmt->execute([$qty,$pid]);
            }
            $pdo->commit();
            $_SESSION['last_order'] = ['date' => date('c'), 'items' => $_SESSION['cart']];
            $_SESSION['cart'] = [];
            header('Location: ?page=thanks'); exit;
        }catch(Exception $e){
            $pdo->rollBack();
            $error = $e->getMessage();
        }
    }
}

// --- Helpers para templates ---
function url($path = ''){ return '?' . ltrim($path,'?'); }

function get_product($pdo, $id){
    $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function format_price($v){ return number_format($v,2,',','.'); }

// --- Cabeçalho HTML ---
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>LojaPHP — Loja de Exemplo</title>
<style>
    body{font-family:Inter,Segoe UI,Arial;max-width:1100px;margin:24px auto;padding:0 12px;color:#222}
    header{display:flex;justify-content:space-between;align-items:center;margin-bottom:18px}
    a.logo{font-weight:700;text-decoration:none;color:#111;font-size:20px}
    nav a{margin-left:12px;text-decoration:none}
    .grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:18px}
    .card{border:1px solid #ddd;padding:12px;border-radius:8px}
    img{max-width:100%;height:auto;border-radius:6px}
    .price{font-weight:700;margin-top:8px}
    .btn{display:inline-block;padding:8px 12px;border-radius:8px;background:#0069d9;color:white;text-decoration:none;border:none;cursor:pointer}
    .btn-outline{background:transparent;border:1px solid #0069d9;color:#0069d9}
    .cart-summary{border:1px solid #eee;padding:12px;border-radius:8px}
    table{width:100%;border-collapse:collapse}
    th,td{padding:8px;border-bottom:1px solid #eee;text-align:left}
    footer{margin-top:36px;color:#666}
    .error{color:#a00}
</style>
</head>
<body>
<header>
    <a href="?" class="logo">LojaPHP</a>
    <div>
        <nav>
            <a href="?">Produtos</a>
            <a href="?page=cart">Carrinho (<?php echo array_sum($_SESSION['cart'] ?? []); ?>)</a>
        </nav>
    </div>
</header>

<main>
<?php
$page = $_GET['page'] ?? 'home';
if($page === 'home'){
    // Lista produtos
    $stmt = $pdo->query('SELECT * FROM products');
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "<h1>Produtos</h1>";
    echo "<div class='grid'>";
    foreach($products as $p){
        echo "<div class='card'>";
        echo "<img src='".htmlspecialchars($p['image'])."' alt='".htmlspecialchars($p['title'])."'>";
        echo "<h3>".htmlspecialchars($p['title'])."</h3>";
        echo "<p>".htmlspecialchars($p['description'])."</p>";
        echo "<div class='price'>R$ ".format_price($p['price'])."</div>";
        echo "<div style='margin-top:8px;'>";
        if($p['stock'] > 0){
            echo "<form method='post' style='display:inline-block'>";
            echo "<input type='hidden' name='action' value='add'>";
            echo "<input type='hidden' name='product_id' value='".intval($p['id'])."'>";
            echo "<input type='number' name='qty' value='1' min='1' max='".intval($p['stock'])."' style='width:64px;padding:6px'>";
            echo " <button class='btn' type='submit'>Comprar</button>";
            echo "</form> ";
        } else {
            echo "<span class='error'>Sem estoque</span>";
        }
        echo " <a class='btn btn-outline' href='?page=product&id=".intval($p['id'])."'>Detalhes</a>";
        echo "</div>";
        echo "</div>";
    }
    echo "</div>";
}

elseif($page === 'product'){
    $id = (int)($_GET['id'] ?? 0);
    $p = get_product($pdo,$id);
    if(!$p){ echo "<p>Produto não encontrado.</p>"; }
    else{
        echo "<a href='?'>← Voltar</a>";
        echo "<div style='display:flex;gap:18px;margin-top:12px'>";
        echo "<div style='flex:1;max-width:420px'><img src='".htmlspecialchars($p['image'])."' alt=''></div>";
        echo "<div style='flex:1'>";
        echo "<h1>".htmlspecialchars($p['title'])."</h1>";
        echo "<p>".nl2br(htmlspecialchars($p['description']))."</p>";
        echo "<div class='price'>R$ ".format_price($p['price'])."</div>";
        echo "<p>Estoque: " . intval($p['stock']) . "</p>";
        if($p['stock'] > 0){
            echo "<form method='post'>";
            echo "<input type='hidden' name='action' value='add'>";
            echo "<input type='hidden' name='product_id' value='".intval($p['id'])."'>";
            echo "Quantidade: <input type='number' name='qty' value='1' min='1' max='".intval($p['stock'])."' style='width:80px;padding:6px;margin-left:6px'>";
            echo "<div style='margin-top:12px'><button class='btn' type='submit'>Adicionar ao carrinho</button></div>";
            echo "</form>";
        } else { echo "<p class='error'>Produto sem estoque.</p>"; }
        echo "</div></div>";
    }
}

elseif($page === 'cart'){
    echo "<h1>Seu Carrinho</h1>";
    if(empty($_SESSION['cart'])){ echo "<p>Seu carrinho está vazio. <a href='?'>Ver produtos</a></p>"; }
    else{
        $ids = array_keys($_SESSION['cart']);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("SELECT * FROM products WHERE id IN ($placeholders)");
        $stmt->execute($ids);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $productsById = [];
        foreach($rows as $r) $productsById[$r['id']] = $r;
        echo "<form method='post'>";
        echo "<input type='hidden' name='action' value='update'>";
        echo "<table><thead><tr><th>Produto</th><th>Preço</th><th>Quantidade</th><th>Total</th><th></th></tr></thead><tbody>";
        $subtotal = 0;
        foreach($_SESSION['cart'] as $pid => $qty){
            $p = $productsById[$pid] ?? null;
            if(!$p) continue;
            $total = $p['price'] * $qty;
            $subtotal += $total;
            echo "<tr>";
            echo "<td><strong>".htmlspecialchars($p['title'])."</strong><br><small>".htmlspecialchars($p['description'])."</small></td>";
            echo "<td>R$ ".format_price($p['price'])."</td>";
            echo "<td><input type='number' name='qty[".intval($pid)."]' value='".intval($qty)."' min='0' max='".intval($p['stock'])."' style='width:84px;padding:6px'></td>";
            echo "<td>R$ ".format_price($total)."</td>";
            echo "<td>";
            echo "<form method='post' style='display:inline'>";
            echo "<input type='hidden' name='action' value='remove'>";
            echo "<input type='hidden' name='product_id' value='".intval($pid)."'>";
            echo "<button class='btn btn-outline' type='submit'>Remover</button>";
            echo "</form>";
            echo "</td>";
            echo "</tr>";
        }
        echo "</tbody></table>";
        echo "<div style='display:flex;justify-content:space-between;align-items:center;margin-top:12px'>";
        echo "<div><button class='btn' type='submit'>Atualizar carrinho</button></div>";
        echo "<div class='cart-summary'><strong>Subtotal: R$ ".format_price($subtotal)."</strong><br><small>Frete simulado na finalização.</small></div>";
        echo "</div>";
        echo "</form>";

        // Checkout
        echo "<hr><h3>Finalizar Compra</h3>";
        echo isset(\$error) ? "<p class='error'>".htmlspecialchars(\$error)."</p>" : "";
        echo "<form method='post'>";
        echo "<input type='hidden' name='action' value='checkout'>";
        echo "<p><label>Nome completo<br><input name='customer_name' required style='width:100%;padding:8px'></label></p>";
        echo "<p><label>E-mail<br><input name='customer_email' type='email' required style='width:100%;padding:8px'></label></p>";
        echo "<p><label>Endereço<br><input name='customer_address' required style='width:100%;padding:8px'></label></p>";
        echo "<p><button class='btn' type='submit'>Pagar (simulado)</button></p>";
        echo "</form>";
    }
}

elseif($page === 'thanks'){
    echo "<h1>Obrigado pela compra!</h1>";
    $order = $_SESSION['last_order'] ?? null;
    if($order){
        echo "<p>Pedido em: " . htmlspecialchars($order['date']) . "</p>";
        echo "<p><a href='?'>Continuar comprando</a></p>";
    } else {
        echo "<p>Pedido não localizado. <a href='?'>Ver produtos</a></p>";
    }
}

else {
    echo "<p>Página não encontrada.</p>";
}
?>
</main>

<footer>
    <p>LojaPHP - exemplo minimalista. Para integrar gateway de pagamento, frete real e separar arquivos, peça para eu modularizar o projeto.</p>
</footer>

</body>
</html>
