<?php
require_once __DIR__ . '/config/db.php';

if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_product') {
        $catId = (int)($_POST['category_id'] ?? 1);
        $name = trim($_POST['name'] ?? '');
        $tagline = trim($_POST['tagline'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        $price = (float)($_POST['price'] ?? 0);
        $discount = (int)($_POST['discount'] ?? 0);
        $stock = (int)($_POST['stock'] ?? 0);
        $image = trim($_POST['image'] ?? 'assets/images/p-notebook.jpg');
        $isTop = isset($_POST['is_top_sale']) ? 1 : 0;

        if ($name !== '' && $price > 0) {
            $stmt = $conn->prepare('INSERT INTO products (category_id, name, tagline, description, price, discount, stock, image, is_top_sale) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->bind_param('isssdiisi', $catId, $name, $tagline, $desc, $price, $discount, $stock, $image, $isTop);
            $stmt->execute();
            $stmt->close();
            $_SESSION['msg'] = 'Product added.';
            $_SESSION['msg_type'] = 'success';
        } else {
            $_SESSION['msg'] = 'A product needs a name and a price above zero.';
            $_SESSION['msg_type'] = 'danger';
        }
        header('Location: admin.php');
        exit;
    }

    if ($action === 'update_product') {
        $pid = (int)($_POST['product_id'] ?? 0);
        $catId = (int)($_POST['category_id'] ?? 1);
        $name = trim($_POST['name'] ?? '');
        $tagline = trim($_POST['tagline'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        $price = (float)($_POST['price'] ?? 0);
        $discount = (int)($_POST['discount'] ?? 0);
        $stock = (int)($_POST['stock'] ?? 0);
        $image = trim($_POST['image'] ?? '');
        $isTop = isset($_POST['is_top_sale']) ? 1 : 0;

        // The row has to still exist: another tab may have deleted it while the
        // form was open, and an UPDATE would then change nothing at all.
        $check = $conn->prepare('SELECT id FROM products WHERE id = ?');
        $check->bind_param('i', $pid);
        $check->execute();
        $productExists = $check->get_result()->fetch_assoc() !== null;
        $check->close();

        if (!$productExists) {
            $_SESSION['msg'] = 'That product does not exist any more.';
            $_SESSION['msg_type'] = 'warning';
        } elseif ($name !== '' && $price > 0 && $image !== '') {
            $stmt = $conn->prepare(
                'UPDATE products
                 SET category_id = ?, name = ?, tagline = ?, description = ?, price = ?,
                     discount = ?, stock = ?, image = ?, is_top_sale = ?
                 WHERE id = ?'
            );
            $stmt->bind_param('isssdiisii', $catId, $name, $tagline, $desc, $price, $discount, $stock, $image, $isTop, $pid);
            $stmt->execute();
            $stmt->close();
            $_SESSION['msg'] = 'Product updated.';
            $_SESSION['msg_type'] = 'success';
        } else {
            // Send the admin back to the same product so the form is still open.
            $_SESSION['msg'] = 'A product needs a name, an image path and a price above zero.';
            $_SESSION['msg_type'] = 'danger';
            header('Location: admin.php?edit=' . $pid);
            exit;
        }
        header('Location: admin.php');
        exit;
    }

    if ($action === 'delete_product') {
        $pid = (int)($_POST['product_id'] ?? 0);
        try {
            $stmt = $conn->prepare('DELETE FROM products WHERE id = ?');
            $stmt->bind_param('i', $pid);
            $stmt->execute();
            $stmt->close();
            $_SESSION['msg'] = 'Product deleted.';
            $_SESSION['msg_type'] = 'info';
        } catch (mysqli_sql_exception $e) {
            $_SESSION['msg'] = 'That product is in a customer order, so it cannot be deleted.';
            $_SESSION['msg_type'] = 'warning';
        }
        header('Location: admin.php');
        exit;
    }

    if ($action === 'update_order') {
        $oid = (int)($_POST['order_id'] ?? 0);
        $status = $_POST['status'] ?? 'pending';
        $stmt = $conn->prepare('UPDATE orders SET status = ? WHERE id = ?');
        $stmt->bind_param('si', $status, $oid);
        $stmt->execute();
        $stmt->close();
        $_SESSION['msg'] = "Order #$oid updated.";
        $_SESSION['msg_type'] = 'success';
        header('Location: admin.php');
        exit;
    }
}

// The product open in the edit form (?edit=ID), if any.
$editProduct = null;
$editId = (int)($_GET['edit'] ?? 0);
if ($editId > 0) {
    $stmt = $conn->prepare('SELECT * FROM products WHERE id = ?');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $editProduct = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$editProduct) {
        $_SESSION['msg'] = 'We cannot find that product.';
        $_SESSION['msg_type'] = 'warning';
        header('Location: admin.php');
        exit;
    }
}

$categories = $conn->query('SELECT * FROM categories ORDER BY id ASC')->fetch_all(MYSQLI_ASSOC);
$products = $conn->query(
    'SELECT p.*, c.name AS category_name
     FROM products p
     INNER JOIN categories c ON c.id = p.category_id
     ORDER BY p.id DESC'
)->fetch_all(MYSQLI_ASSOC);
$orders = $conn->query('SELECT * FROM orders ORDER BY id DESC')->fetch_all(MYSQLI_ASSOC);

$productCount = count($products);
$orderCount = count($orders);
$revenue = 0.0;
foreach ($orders as $o) {
    if ($o['status'] !== 'cancelled') {
        $revenue += (float)$o['total_amount'];
    }
}
$lowStock = 0;
foreach ($products as $p) {
    if ((int)$p['stock'] < 10) {
        $lowStock++;
    }
}

$pageTitle = 'Admin | KMMFA School Store';
require_once __DIR__ . '/includes/header.php';
?>

<header class="admin-head">
    <div class="shell">
        <h1>Admin</h1>
        <p>Products, stock and orders for KMMFA School Store.</p>
    </div>
</header>

<div class="shell">
    <div class="row g-3 stat-row">
        <div class="col-6 col-lg-3">
            <div class="stat"><span>Products</span><strong><?php echo $productCount; ?></strong></div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat"><span>Orders</span><strong><?php echo $orderCount; ?></strong></div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat"><span>Revenue</span><strong><?php echo money($revenue); ?></strong></div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat"><span>Low stock</span><strong><?php echo $lowStock; ?></strong></div>
        </div>
    </div>

    <div class="admin-grid">
        <?php if ($editProduct): ?>
        <section class="panel">
            <div class="panel-head">
                <h2>Edit product</h2>
                <span class="card-cat">#<?php echo (int)$editProduct['id']; ?> &middot; <?php echo e($editProduct['name']); ?></span>
            </div>
            <div class="panel-body">
                <form class="admin-form" action="admin.php" method="post">
                    <input type="hidden" name="action" value="update_product">
                    <input type="hidden" name="product_id" value="<?php echo (int)$editProduct['id']; ?>">
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <div class="field">
                                <label for="edit-name">Name</label>
                                <input type="text" name="name" id="edit-name" value="<?php echo e($editProduct['name']); ?>" required>
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="field">
                                <label for="edit-tagline">Tagline</label>
                                <input type="text" name="tagline" id="edit-tagline" value="<?php echo e($editProduct['tagline']); ?>" placeholder="One short line">
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="field">
                                <label for="edit-category_id">Category</label>
                                <select name="category_id" id="edit-category_id">
                                    <?php foreach ($categories as $c): ?>
                                        <option value="<?php echo (int)$c['id']; ?>"<?php echo (int)$c['id'] === (int)$editProduct['category_id'] ? ' selected' : ''; ?>><?php echo e($c['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="field">
                                <label for="edit-image">Image path</label>
                                <input type="text" name="image" id="edit-image" value="<?php echo e($editProduct['image']); ?>" required>
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="field">
                                <label for="edit-price">Price (E&pound;)</label>
                                <input type="number" name="price" id="edit-price" step="0.01" min="1" value="<?php echo e($editProduct['price']); ?>" required>
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="field">
                                <label for="edit-discount">Discount (%)</label>
                                <input type="number" name="discount" id="edit-discount" min="0" max="90" value="<?php echo (int)$editProduct['discount']; ?>">
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="field">
                                <label for="edit-stock">Stock</label>
                                <input type="number" name="stock" id="edit-stock" min="0" value="<?php echo (int)$editProduct['stock']; ?>">
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="field">
                                <label for="edit-is_top_sale">Featured</label>
                                <select name="is_top_sale" id="edit-is_top_sale">
                                    <option value="0"<?php echo (int)$editProduct['is_top_sale'] === 0 ? ' selected' : ''; ?>>No</option>
                                    <option value="1"<?php echo (int)$editProduct['is_top_sale'] === 1 ? ' selected' : ''; ?>>Yes, show in The latest</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="field">
                                <label for="edit-description">Description</label>
                                <textarea name="description" id="edit-description" rows="3"><?php echo e($editProduct['description']); ?></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="form-actions admin-actions">
                        <button class="btn" type="submit">Save changes</button>
                        <a class="btn btn--ghost" href="admin.php">Cancel</a>
                    </div>
                </form>
            </div>
        </section>
        <?php endif; ?>

        <section class="panel">
            <div class="panel-head">
                <h2>Add a product</h2>
                <span class="card-cat">Appears in the store right away</span>
            </div>
            <div class="panel-body">
                <form class="admin-form" action="admin.php" method="post">
                    <input type="hidden" name="action" value="add_product">
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <div class="field">
                                <label for="name">Name</label>
                                <input type="text" name="name" id="name" required>
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="field">
                                <label for="tagline">Tagline</label>
                                <input type="text" name="tagline" id="tagline" placeholder="One short line">
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="field">
                                <label for="category_id">Category</label>
                                <select name="category_id" id="category_id">
                                    <?php foreach ($categories as $c): ?>
                                        <option value="<?php echo (int)$c['id']; ?>"><?php echo e($c['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="field">
                                <label for="image">Image path</label>
                                <input type="text" name="image" id="image" value="assets/images/p-notebook.jpg">
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="field">
                                <label for="price">Price (E&pound;)</label>
                                <input type="number" name="price" id="price" step="0.01" min="1" required>
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="field">
                                <label for="discount">Discount (%)</label>
                                <input type="number" name="discount" id="discount" min="0" max="90" value="0">
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="field">
                                <label for="stock">Stock</label>
                                <input type="number" name="stock" id="stock" min="0" value="0">
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="field">
                                <label for="is_top_sale">Featured</label>
                                <select name="is_top_sale" id="is_top_sale">
                                    <option value="0">No</option>
                                    <option value="1">Yes, show in The latest</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="field">
                                <label for="description">Description</label>
                                <textarea name="description" id="description" rows="3"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="form-actions" style="max-width: 240px;">
                        <button class="btn" type="submit">Add product</button>
                    </div>
                </form>
            </div>
        </section>

        <section class="panel">
            <div class="panel-head">
                <h2>Products</h2>
                <span class="card-cat"><?php echo $productCount; ?> in the catalogue</span>
            </div>
            <div class="table-scroll table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th><span class="visually-hidden">Image</span></th>
                            <th>Name</th>
                            <th>Category</th>
                            <th>Price</th>
                            <th>Discount</th>
                            <th>Stock</th>
                            <th>Featured</th>
                            <th><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($products as $p): ?>
                            <tr>
                                <td><img src="<?php echo e($p['image']); ?>" alt=""></td>
                                <td><?php echo e($p['name']); ?></td>
                                <td><?php echo e($p['category_name']); ?></td>
                                <td><?php echo money((float)$p['price']); ?></td>
                                <td><?php echo (int)$p['discount']; ?>%</td>
                                <td><?php echo (int)$p['stock']; ?></td>
                                <td><?php echo (int)$p['is_top_sale'] === 1 ? 'Yes' : '&mdash;'; ?></td>
                                <td class="row-actions">
                                    <a class="link-button" href="admin.php?edit=<?php echo (int)$p['id']; ?>">Edit</a>
                                    <form class="inline-form" action="admin.php" method="post"
                                          data-confirm="Delete this product? This cannot be undone.">
                                        <input type="hidden" name="action" value="delete_product">
                                        <input type="hidden" name="product_id" value="<?php echo (int)$p['id']; ?>">
                                        <button class="link-button" type="submit">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel">
            <div class="panel-head">
                <h2>Orders</h2>
                <span class="card-cat"><?php echo $orderCount; ?> placed</span>
            </div>
            <div class="table-scroll table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Order</th>
                            <th>Customer</th>
                            <th>Phone</th>
                            <th>Address</th>
                            <th>Total</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($orders)): ?>
                            <tr><td colspan="6">No orders yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($orders as $o): ?>
                            <tr>
                                <td>#<?php echo (int)$o['id']; ?><br><span class="order-date"><?php echo e($o['created_at']); ?></span></td>
                                <td><?php echo e($o['customer_name']); ?></td>
                                <td><?php echo e($o['phone']); ?></td>
                                <td><?php echo e($o['address']); ?></td>
                                <td><?php echo money((float)$o['total_amount']); ?></td>
                                <td>
                                    <form class="inline-form" action="admin.php" method="post">
                                        <input type="hidden" name="action" value="update_order">
                                        <input type="hidden" name="order_id" value="<?php echo (int)$o['id']; ?>">
                                        <select class="status-select" name="status" onchange="this.form.submit()">
                                            <?php foreach (['pending', 'confirmed', 'shipped', 'cancelled'] as $st): ?>
                                                <option value="<?php echo $st; ?>"<?php echo $o['status'] === $st ? ' selected' : ''; ?>><?php echo ucfirst($st); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
