<?php
/**
 * Dynamic OpenGraph & Social Crawler Gateway for Oh My Gudness (React SPA)
 * 
 * Serves index.html directly to human browsers, but intercepts social media crawlers
 * (WhatsApp, Facebook, Instagram, Twitter, LinkedIn, Telegram, etc.) to dynamically inject
 * exact product/category OpenGraph meta tags, titles, and images.
 */

$userAgent = strtolower($_SERVER['HTTP_USER_AGENT'] ?? '');
$isCrawler = preg_match(
    '/(facebookexternalhit|facebot|whatsapp|twitterbot|linkedinbot|telegrambot|slackbot|discordbot|skypeuripreview|pinterest|googlebot|bingbot|applebot)/i',
    $userAgent
);

$htmlFile = __DIR__ . '/index.html';
if (!file_exists($htmlFile)) {
    http_response_code(404);
    echo "Site temporarily unavailable.";
    exit;
}

// 1. If human user, serve standard React SPA HTML directly
if (!$isCrawler) {
    header('Content-Type: text/html; charset=UTF-8');
    readfile($htmlFile);
    exit;
}

// 2. Crawler detected: determine requested entity
$html = file_get_contents($htmlFile);
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$requestPath = parse_url($requestUri, PHP_URL_PATH) ?: '/';
$host = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'ohmygudness.in');

$ogTitle = "OMG – Oh My Gudness | Luxury Floral Arrangements & Gifts in Bangalore";
$ogDesc = "Bangalore's premier floral & surprise house. Handcrafted fresh bouquets, curated luxury hampers, and bespoke surprise experiences with guaranteed 2-hour express delivery.";
$ogImage = $host . "/images/hero/hero_luxury_store.jpg";
$canonicalUrl = $host . ($requestPath === '/' ? '/' : rtrim($requestPath, '/'));
$ogUrl = $canonicalUrl;
$ogType = "website";
$robotsMeta = "index, follow";
$extraJsonLd = "";
$crawlerSemanticHtml = "";

// Extract possible product slug or category from URL or Query
$slug = '';
$category = '';

if (preg_match('#/(?:product|products)/([a-zA-Z0-9_-]+)#', $requestPath, $matches)) {
    $slug = $matches[1];
} elseif (isset($_GET['product'])) {
    $slug = trim($_GET['product']);
} elseif (isset($_GET['slug'])) {
    $slug = trim($_GET['slug']);
}

if (isset($_GET['category'])) {
    $category = trim($_GET['category']);
}

// Category mappings
$categoryMeta = [
    'flower-arrangements' => [
        'title' => "Oh My Bloom's – Fresh Floral Bouquets & Luxury Stems in Bangalore | OMG",
        'desc' => "Order handcrafted fresh flower bouquets, roses, lilies & exotic stems in Bangalore with 2-hour express same-day delivery from Oh My Gudness.",
        'image' => $host . "/images/banners/banner_blooms.jpg"
    ],
    'gift-hampers' => [
        'title' => "Oh My Love's – Luxury Gift Hampers & Gourmet Treats in Bangalore | OMG",
        'desc' => "Curated luxury gift hampers with artisan chocolates, fresh blooms, and velvet keepsake packaging delivered across Bangalore.",
        'image' => $host . "/images/banners/banner_loves.jpg"
    ],
    'signature-collection' => [
        'title' => "Oh My Signature's – Rare Exotic Blooms & Bespoke Vessels | OMG Bangalore",
        'desc' => "Our flagship collection of rare exotic flowers, handcrafted ceramic vessels, and architectural floral arrangements in Bangalore.",
        'image' => $host . "/images/banners/banner_signatures.jpg"
    ],
    'occasions' => [
        'title' => "Oh My Moment's – Birthday, Anniversary & Proposal Flowers | OMG Bangalore",
        'desc' => "Handcrafted floral masterpieces tailored for birthdays, anniversaries, proposals, and royal celebrations in Bangalore.",
        'image' => $host . "/images/banners/banner_moments.jpg"
    ],
    'custom-orders' => [
        'title' => "Oh My Customisation's – Bespoke Made-to-Order Floristry | OMG Bangalore",
        'desc' => "Bespoke floral & hamper designs created exclusively for your vision with personalized florist consultations in Bangalore.",
        'image' => $host . "/images/banners/banner_customisations.jpg"
    ]
];

$noIndexPaths = ['/cart', '/checkout', '/login', '/signup', '/verify-otp', '/forgot-password', '/orders', '/profile', '/wishlist'];
foreach ($noIndexPaths as $np) {
    if ($requestPath === $np || strpos($requestPath, $np . '/') === 0) {
        $robotsMeta = "noindex, nofollow";
        break;
    }
}

// Helper to lazily connect DB only for crawlers
function getCrawlerDb() {
    try {
        $configFile = __DIR__ . '/backend/config.php';
        if (!file_exists($configFile)) {
            $configFile = __DIR__ . '/../backend/config.php';
        }
        if (file_exists($configFile)) {
            require_once $configFile;
            if (session_status() === PHP_SESSION_ACTIVE) {
                @session_write_close();
            }
            if (class_exists('Database')) {
                return (new Database())->getConnection();
            }
        }
    } catch (Exception $e) {}
    return null;
}

// Helper to build ItemList JSON-LD & semantic links for homepage/category crawlers
function buildCatalogCrawlerData($db, $host, $category = '') {
    if (!$db) return ['', ''];
    try {
        $sql = "SELECT name, slug, price FROM products WHERE is_active = 1 AND category NOT IN ('surprise_experience', 'subscription')";
        $params = [];
        if ($category !== '') {
            $sql .= " AND category = :cat";
            $params[':cat'] = $category;
        }
        $sql .= " ORDER BY created_at DESC LIMIT 30";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($rows)) return ['', ''];

        $items = [];
        $linksHtml = '<ul>';
        foreach ($rows as $idx => $r) {
            if (empty($r['slug'])) continue;
            $u = $host . '/product/' . urlencode($r['slug']);
            $items[] = ['@type' => 'ListItem', 'position' => $idx + 1, 'url' => $u, 'name' => $r['name']];
            $linksHtml .= '<li><a href="' . htmlspecialchars($u) . '">' . htmlspecialchars($r['name']) . ' – ₹' . number_format((float)$r['price']) . '</a></li>';
        }
        $linksHtml .= '</ul>';
        $jsonLd = !empty($items)
            ? '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org', '@type' => 'ItemList', 'itemListElement' => $items], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . '</script>'
            : '';
        return [$jsonLd, $linksHtml];
    } catch (Exception $e) {
        return ['', ''];
    }
}

// Check route / category / product
if ($category && isset($categoryMeta[$category])) {
    $ogTitle = $categoryMeta[$category]['title'];
    $ogDesc = $categoryMeta[$category]['desc'];
    $ogImage = $categoryMeta[$category]['image'];
    $canonicalUrl = $host . '/products?category=' . urlencode($category);
    $ogUrl = $canonicalUrl;
    [$extraJsonLd, $catLinks] = buildCatalogCrawlerData(getCrawlerDb(), $host, $category);
    $crawlerSemanticHtml = '<main><h1>' . htmlspecialchars($ogTitle) . '</h1><p>' . htmlspecialchars($ogDesc) . '</p>' . $catLinks . '<p><a href="' . htmlspecialchars($host) . '/products">View All Collections</a></p></main>';
} elseif ($requestPath === '/' || $requestPath === '') {
    [$extraJsonLd, $homeLinks] = buildCatalogCrawlerData(getCrawlerDb(), $host, '');
    $crawlerSemanticHtml = '<main><h1>' . htmlspecialchars($ogTitle) . '</h1><p>' . htmlspecialchars($ogDesc) . '</p><nav><a href="/products?category=flower-arrangements">Oh My Bloom\'s</a> <a href="/products?category=gift-hampers">Oh My Love\'s</a> <a href="/products?category=signature-collection">Oh My Signature\'s</a> <a href="/surprise-services">Oh My Moment\'s</a> <a href="/subscriptions">Subscriptions</a></nav>' . $homeLinks . '</main>';
} elseif ($requestPath === '/products') {
    $ogTitle = "Shop Luxury Bouquets, Floral Arrangements & Gift Hampers in Bangalore | OMG";
    $ogDesc = "Browse fresh rose bouquets, luxury floral vases, gift hampers, and bespoke occasion arrangements with same-day delivery across Bangalore.";
    $ogImage = $host . "/images/banners/banner_blooms.jpg";
    [$extraJsonLd, $prodLinks] = buildCatalogCrawlerData(getCrawlerDb(), $host, '');
    $crawlerSemanticHtml = '<main><h1>' . htmlspecialchars($ogTitle) . '</h1><p>' . htmlspecialchars($ogDesc) . '</p><nav><a href="/products?category=flower-arrangements">Oh My Bloom\'s</a> <a href="/products?category=gift-hampers">Oh My Love\'s</a> <a href="/products?category=signature-collection">Oh My Signature\'s</a> <a href="/surprise-services">Oh My Moment\'s</a></nav>' . $prodLinks . '</main>';
} elseif (strpos($requestPath, 'surprise-services') !== false) {
    $ogTitle = "Bespoke Surprise & Proposal Planning Services in Bangalore | OMG";
    $ogDesc = "Experience the magic of Oh My Moment's. Rooftop candlelight dinners, secret proposals, private yachts, fairy-light canopies & midnight serenades orchestrated in Bangalore.";
    $ogImage = $host . "/images/hero/hero_surprise_moment.jpg";
    $crawlerSemanticHtml = '<main><h1>' . htmlspecialchars($ogTitle) . '</h1><p>' . htmlspecialchars($ogDesc) . '</p></main>';
} elseif ($requestPath === '/subscriptions') {
    $ogTitle = "Floral Delivery Subscriptions in Bangalore — Monthly, Quarterly & Annual | OMG";
    $ogDesc = "Never miss a birthday or anniversary. Subscribe to occasion-timed luxury floral & hamper deliveries in Bangalore.";
} elseif ($requestPath === '/about') {
    $ogTitle = "About Us | OMG – Oh My Gudness Bangalore";
    $ogDesc = "Discover the story behind Oh My Gudness (OMG) — Bangalore's luxury floral boutique and bespoke surprise house founded by Aishwarya Setty.";
} elseif ($requestPath === '/faq') {
    $ogTitle = "Frequently Asked Questions | OMG – Oh My Gudness Bangalore";
    $ogDesc = "Answers to common questions about Bangalore flower delivery slots, midnight surprises, bloom freshness guarantees, customisation, and order tracking.";
} elseif ($requestPath === '/delivery-info') {
    $ogTitle = "Bangalore Flower Delivery & Shipping Info | OMG – Oh My Gudness";
    $ogDesc = "Same-day express flower delivery, scheduled time slots, and 12:00 AM midnight surprise delivery across Indiranagar, Koramangala, Whitefield & all Bangalore zones.";
} elseif ($requestPath === '/terms') {
    $ogTitle = "Legal & Policies | OMG – Oh My Gudness";
    $ogDesc = "Read Oh My Gudness terms & conditions, privacy policy, refund & cancellation policy, and Bangalore shipping policy.";
} elseif ($slug) {
    // Lookup product from DB if available
    try {
        $db = getCrawlerDb();
        if ($db) {
            $stmt = $db->prepare("SELECT id, name, slug, description, price, category, image, images, stock_status, sku, rating, rating_count FROM products WHERE (slug = :slug OR id = :id) AND is_active = 1 LIMIT 1");
            $stmt->execute([':slug' => $slug, ':id' => $slug]);
            $prod = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($prod) {
                        $prodUrl = $host . '/product/' . urlencode($prod['slug'] ?: $slug);
                        $canonicalUrl = $prodUrl;
                        $ogUrl = $prodUrl;
                        $ogTitle = htmlspecialchars($prod['name']) . " – ₹" . number_format((float)$prod['price']) . " | Buy Online Bangalore | OMG";
                        $cleanDesc = trim(strip_tags($prod['description'] ?? ''));
                        if (strlen($cleanDesc) > 160) {
                            $cleanDesc = substr($cleanDesc, 0, 157) . '...';
                        }
                        $ogDesc = $cleanDesc ?: "Order " . htmlspecialchars($prod['name']) . " handcrafted with fresh blooms. Express same-day delivery across Bangalore.";

                        $img = $prod['image'] ?: '';
                        if (empty($img) && !empty($prod['images'])) {
                            $decoded = json_decode($prod['images'], true);
                            if (is_array($decoded) && !empty($decoded[0])) {
                                $img = $decoded[0];
                            }
                        }
                        if ($img) {
                            $ogImage = (strpos($img, 'http') === 0) ? $img : ($host . (strpos($img, '/') === 0 ? '' : '/') . $img);
                        }
                        $ogType = "product";

                        $availabilityUrl = ($prod['stock_status'] ?? 'in_stock') === 'out_of_stock'
                            ? 'https://schema.org/OutOfStock'
                            : 'https://schema.org/InStock';
                        $productSchema = [
                            '@context' => 'https://schema.org/',
                            '@type' => 'Product',
                            'name' => $prod['name'],
                            'image' => [$ogImage],
                            'description' => $ogDesc,
                            'sku' => $prod['sku'] ?: $prod['id'],
                            'brand' => ['@type' => 'Brand', 'name' => 'Oh My Gudness'],
                            'offers' => [
                                '@type' => 'Offer',
                                'url' => $prodUrl,
                                'priceCurrency' => 'INR',
                                'price' => (float)$prod['price'],
                                'availability' => $availabilityUrl,
                                'itemCondition' => 'https://schema.org/NewCondition',
                                'seller' => ['@type' => 'Organization', 'name' => 'Oh My Gudness']
                            ]
                        ];
                        if (!empty($prod['rating']) && (float)$prod['rating'] > 0) {
                            $productSchema['aggregateRating'] = [
                                '@type' => 'AggregateRating',
                                'ratingValue' => (float)$prod['rating'],
                                'reviewCount' => max(1, (int)($prod['rating_count'] ?? 1))
                            ];
                        }
                        $breadcrumbSchema = [
                            '@context' => 'https://schema.org',
                            '@type' => 'BreadcrumbList',
                            'itemListElement' => [
                                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $host . '/'],
                                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Shop', 'item' => $host . '/products'],
                                ['@type' => 'ListItem', 'position' => 3, 'name' => $prod['name'], 'item' => $prodUrl]
                            ]
                        ];
                        $extraJsonLd = '<script type="application/ld+json">' . json_encode($productSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . '</script>'
                            . '<script type="application/ld+json">' . json_encode($breadcrumbSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . '</script>';
                        $crawlerSemanticHtml = '<main><h1>' . htmlspecialchars($prod['name']) . '</h1><p>Price: ₹' . number_format((float)$prod['price']) . '</p><p>' . htmlspecialchars($cleanDesc ?: $ogDesc) . '</p><p>Same-day express delivery in Bangalore by Oh My Gudness.</p><p><a href="' . htmlspecialchars($host) . '/products">Explore All Floral Arrangements</a></p></main>';
            } else {
                http_response_code(404);
                $robotsMeta = "noindex, nofollow";
            }
        }
    } catch (Exception $e) {
        // Fallback gracefully to default
    }
}

// 3. Replace default OpenGraph, Canonical, Robots & Meta Tags with Dynamic Content
$html = preg_replace('/<title>.*?<\/title>/i', '<title>' . $ogTitle . '</title>', $html);
$html = preg_replace('/<meta\s+name=["\']description["\']\s+content=["\'].*?["\']\s*\/?>/i', '<meta name="description" content="' . htmlspecialchars($ogDesc) . '" />', $html);
$html = preg_replace('/<link\s+rel=["\']canonical["\']\s+href=["\'].*?["\']\s*\/?>/i', '<link rel="canonical" href="' . htmlspecialchars($canonicalUrl) . '" />', $html);

// OpenGraph tags replacement
$html = preg_replace('/<meta\s+property=["\']og:title["\']\s+content=["\'].*?["\']\s*\/?>/i', '<meta property="og:title" content="' . htmlspecialchars($ogTitle) . '" />', $html);
$html = preg_replace('/<meta\s+property=["\']og:description["\']\s+content=["\'].*?["\']\s*\/?>/i', '<meta property="og:description" content="' . htmlspecialchars($ogDesc) . '" />', $html);
$html = preg_replace('/<meta\s+property=["\']og:image["\']\s+content=["\'].*?["\']\s*\/?>/i', '<meta property="og:image" content="' . htmlspecialchars($ogImage) . '" />', $html);
$html = preg_replace('/<meta\s+property=["\']og:image:secure_url["\']\s+content=["\'].*?["\']\s*\/?>/i', '<meta property="og:image:secure_url" content="' . htmlspecialchars($ogImage) . '" />', $html);
$html = preg_replace('/<meta\s+property=["\']og:url["\']\s+content=["\'].*?["\']\s*\/?>/i', '<meta property="og:url" content="' . htmlspecialchars($ogUrl) . '" />', $html);
$html = preg_replace('/<meta\s+property=["\']og:type["\']\s+content=["\'].*?["\']\s*\/?>/i', '<meta property="og:type" content="' . htmlspecialchars($ogType) . '" />', $html);

// Twitter tags replacement
$html = preg_replace('/<meta\s+name=["\']twitter:title["\']\s+content=["\'].*?["\']\s*\/?>/i', '<meta name="twitter:title" content="' . htmlspecialchars($ogTitle) . '" />', $html);
$html = preg_replace('/<meta\s+name=["\']twitter:description["\']\s+content=["\'].*?["\']\s*\/?>/i', '<meta name="twitter:description" content="' . htmlspecialchars($ogDesc) . '" />', $html);
$html = preg_replace('/<meta\s+name=["\']twitter:image["\']\s+content=["\'].*?["\']\s*\/?>/i', '<meta name="twitter:image" content="' . htmlspecialchars($ogImage) . '" />', $html);

// Inject robots meta + server-side JSON-LD in <head>
$headInject = '<meta name="robots" content="' . $robotsMeta . '" />' . $extraJsonLd;
$html = str_replace('</head>', $headInject . "\n</head>", $html);

// Inject semantic fallback content for crawlers inside <body>
if (!empty($crawlerSemanticHtml)) {
    $html = str_replace('<div id="root"></div>', '<div id="root"></div><div aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;">' . $crawlerSemanticHtml . '</div>', $html);
}

// Output HTML to crawler
header('Content-Type: text/html; charset=UTF-8');
echo $html;
exit;

