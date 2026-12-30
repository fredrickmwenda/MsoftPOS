@php
    $ecommerceSetup = \App\Models\EcommerceSetup::allGrouped();
    $identitySettings = $ecommerceSetup['identity'] ?? [];
    $contactSettings = $ecommerceSetup['contact'] ?? [];
    $addressSettings = $ecommerceSetup['address'] ?? [];

    // Helper to safely resolve public path for images (logos, favicons)
    // If the DB only stores the filename (e.g., 'logo.png'), it prepends 'logo/'
    $resolveAssetPath = function ($path, $defaultDir = 'logo') {
        if (empty($path)) return null;
        // If it's already a full URL (http://...) or contains a slash (logo/img.png)
        if (filter_var($path, FILTER_VALIDATE_URL) || str_contains($path, '/')) {
            return $path;
        }
        // Otherwise, assume it's just a filename and prepend the directory
        return $defaultDir . '/' . $path;
    };

    $siteTitle = $identitySettings['name'] ?? config('app.name', 'JoexPOS');
    $siteLogo = $resolveAssetPath($identitySettings['logo'] ?? null, 'logo');
    $siteFavicon = null;
    $companyName = $identitySettings['name'] ?? $siteTitle;
    $storeDescription = $identitySettings['description'] ?? '';
    $phoneNumber = $contactSettings['phone'] ?? '';
    $whatsappNumber = $contactSettings['whatsapp'] ?? $phoneNumber;
    $emailAddress = $contactSettings['email'] ?? '';
    $address = $addressSettings['location'] ?? '';

    // Normalize WhatsApp number (strip non-digits, ensure country code)
    $whatsappNumber = preg_replace('/[^0-9]/', '', $whatsappNumber);
    if (substr($whatsappNumber, 0, 1) === '0') {
        // Convert local Ghana format like 0245168718 -> 233245168718
        $whatsappNumber = '233' . substr($whatsappNumber, 1);
    }

    // Calculate real cart count from session
    $cartItems = session()->get('cart', []);
    $cartCount = 0;
    foreach ($cartItems as $item) {
        $cartCount += $item['quantity'] ?? 0;
    }

    // Calculate real wishlist count from database
    $wishlistCount = 0;
    if (auth()->guard('customer')->check()) {
        $wishlistCount = \App\Models\Wishlist::where('customer_id', auth()->guard('customer')->id())->count();
    }

    $storeDesign = $ecommerceSetup['design'] ?? [];
    $storeColor = function ($key, $fallback) use ($storeDesign) {
        $color = $storeDesign[$key] ?? $fallback;
        return is_string($color) && preg_match('/\\A#[0-9A-Fa-f]{6}\\z/', $color) ? $color : $fallback;
    };
    $storeFont = in_array($storeDesign['font_family'] ?? 'Inter', ['Inter', 'Arial', 'Roboto', 'Georgia'], true)
        ? $storeDesign['font_family'] ?? 'Inter' : 'Inter';
    $storeWidth = ['compact' => '1040px', 'standard' => '1220px', 'wide' => '1440px'][$storeDesign['content_width'] ?? 'standard'] ?? '1220px';
    $storeRadius = ($storeDesign['corner_style'] ?? 'rounded') === 'square' ? '2px' : '12px';
@endphp

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $siteTitle }} | Storefront</title>

    <!-- Dynamic Favicon -->
    @if($siteFavicon)
        <link rel="icon" href="{{ asset($siteFavicon) }}" type="image/x-icon">
    @endif

    <meta name="description" content="Modern ecommerce storefront powered by the JoexPOS inventory.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Roboto:wght@400;500;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/frontend.css') }}">
    <style>
        body.storefront-page {
            --ark-green: {{ $storeColor('primary_color', '#0d5a39') }};
            --ark-green-deep: {{ $storeColor('secondary_color', '#0a382b') }};
            --ark-gold: {{ $storeColor('accent_color', '#d5a61c') }};
            --ark-gold-soft: color-mix(in srgb, var(--ark-gold) 22%, white);
            --ark-line: color-mix(in srgb, var(--ark-green) 14%, transparent);
            --ark-ivory: {{ $storeColor('background_color', '#f7f5f1') }};
            --ark-card: {{ $storeColor('surface_color', '#ffffff') }};
            --ark-ink: {{ $storeColor('text_color', '#17342b') }};
            --store-content-width: {{ $storeWidth }};
            --store-radius: {{ $storeRadius }};
            font-family: '{{ $storeFont }}', sans-serif;
            background: var(--ark-ivory);
        }
        body.storefront-page .btn,
        body.storefront-page .customer-link,
        body.storefront-page .cart-pill,
        body.storefront-page .category-card,
        body.storefront-page .product-card,
        body.storefront-page .add-to-cart,
        body.storefront-page .deal-banner { border-radius: var(--store-radius); }
        body.storefront-page .wishlist-count { background: var(--ark-green); }
    </style>
    @stack('styles')
</head>
<body class="storefront-page">
    <div class="announcement-bar">
        <div class="container announcement-inner">
            <span>🚚 Free delivery in Accra on orders over {{ $currencyCode }} 1,000</span>
            <div class="announcement-right">
                <span>Call or WhatsApp: <strong>{{ $phoneNumber }}</strong></span>
                @include('frontend.partials.social-links', ['context' => 'announcement'])
            </div>
        </div>
    </div>

    <header class="store-header">
        <div class="container topbar-row">
            <a href="{{ route('shop.index') }}" class="brand-mark">
                @if($siteLogo)
                    <img src="{{ asset($siteLogo) }}" alt="{{ $siteTitle }}" style="max-height: 40px; max-width: 150px; object-fit: contain;">
                @else
                    <span class="brand-icon">✦</span>
                    <span class="brand-text">
                        <strong>{{ $siteTitle }}</strong>
                        <small>{{ $companyName }}</small>
                    </span>
                @endif
            </a>

            <form class="search-box" method="GET" action="{{ route('all.products') }}">
                <span class="search-icon">⌕</span>
                <input type="search" name="q" value="{{ request('q') }}" placeholder="What are you looking for?">
                <button type="submit">Search</button>
            </form>

            <div class="header-actions">
                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $phoneNumber) }}" class="help-link">
                    Need help? <strong>{{ $phoneNumber }}</strong>
                </a>

                <!-- Authentication Logic for Customer -->
                @auth('customer')
                    <a href="{{ route('customer.dashboard') }}" class="customer-link">My Account</a>
                @else
                    <a href="{{ route('customer.login') }}" class="customer-link">Sign in / Register</a>
                @endauth

                <!-- Wishlist Icon -->
                <a href="{{ route('customer.wishlist') }}" class="customer-link" title="My Wishlist" style="display: flex; align-items: center; gap: 6px;">
                    ♡ <span id="wishlist-count" style="background: var(--ark-green); color: #fff; border-radius: 50%; width: 18px; height: 18px; display: flex; align-items: center; justify-content: center; font-size: 10px; font-weight: 700;">{{ $wishlistCount }}</span>
                </a>

                <!-- Cart Icon with real count -->
                <a href="{{ route('cart.index') }}" class="cart-pill">Cart <span>{{ $cartCount }}</span></a>
            </div>
        </div>

        <div class="container nav-row">
            <a href="#categories" class="shop-category-btn">☰ Shop categories</a>
            <a href="#products">Featured products</a>
            <a href="#">Special offers</a>
            <a href="{{ route('track.order') }}">Track order</a>
            <a href="{{ route('contact.us') }}">Contact us</a>
            <span> {{ $address }}</span>
        </div>
    </header>

    <main class="storefront-main">
        @yield('content')
    </main>

    <footer class="store-footer">
        <div class="container footer-grid">
            <div>
                <h4>{{ $siteTitle }}</h4>
                @if($storeDescription)
                    <p>{{ $storeDescription }}</p>
                @endif

                @php
                    $whatsappMessage = urlencode("Hello " . $siteTitle . ", I would like to make an inquiry.");
                @endphp

                <a href="https://wa.me/{{ $whatsappNumber }}?text={{ $whatsappMessage }}" target="_blank" rel="noopener noreferrer" class="whatsapp-link">
                    Chat with us on WhatsApp
                </a>
            </div>

            <div>
                <h4>SHOP</h4>
                <ul>
                    @php
                        $footerCategories = \App\Models\Category::where('is_active', true)
                            ->orderBy('name')
                            ->take(5)
                            ->get();
                    @endphp

                    @foreach($footerCategories as $category)
                        <li>
                            <a href="{{ route('shop.index') }}?category={{ \Illuminate\Support\Str::slug($category->name) }}">
                                {{ $category->name }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>

            <div>
                <h4>Policies</h4>
                <ul>
                    @forelse($footerPolicies as $policy)
                    <li><a href="{{ route('policy.show', $policy) }}">{{ $policy->title }}</a></li>


                @empty
                    {{-- No policies yet --}}
                @endforelse
                </ul>
            </div>

            <div>
                <h4>CONTACT US</h4>
                @php
                    $footerContact = $contactSettings;
                    $footerAddress = $addressSettings;
                    $footerLocations = array_filter([
                        $footerAddress['location'] ?? '',
                        $footerAddress['location_two'] ?? '',
                    ]);
                    $footerHours = $ecommerceSetup['hours'] ?? [];
                    $footerPhone = $footerContact['phone'] ?? '';
                    $footerEmail = $footerContact['email'] ?? '';
                    $footerSupportEmail = $footerContact['support_email'] ?? '';
                @endphp
                <ul>
                    @foreach($footerLocations as $location)
                        <li>{{ $location }}</li>
                    @endforeach
                    @foreach($footerHours as $day => $hours)
                        @if($day && $hours)
                            <li>{{ $day }}: {{ $hours }}</li>
                        @endif
                    @endforeach
                    @if($footerPhone)
                        <li>Phone: <a href="tel:{{ preg_replace('/[^0-9+]/', '', $footerPhone) }}">{{ $footerPhone }}</a></li>
                    @endif
                    @if($footerEmail)
                        <li>Email: <a href="mailto:{{ $footerEmail }}">{{ $footerEmail }}</a></li>
                    @endif
                    @if($footerSupportEmail && $footerSupportEmail !== $footerEmail)
                        <li>Support: <a href="mailto:{{ $footerSupportEmail }}">{{ $footerSupportEmail }}</a></li>
                    @endif
                </ul>

                @include('frontend.partials.social-links', ['context' => 'footer'])
            </div>

        </div>
        <div class="container footer-bottom">
            <span>© {{ date('Y') }} {{ $siteTitle }}. All rights reserved.</span>

        </div>
    </footer>

    <script>
        document.addEventListener('click', function (event) {
            const link = event.target.closest('.pagination a');
            if (!link) return;

            event.preventDefault();
            const url = link.getAttribute('href');

            fetch(url, {
                method: 'GET',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(response => response.text())
            .then(html => {
                const parser = new DOMParser();
                const doc = parser.parseFromString(html, 'text/html');
                const grid = doc.querySelector('#store-products-grid');
                const pager = doc.querySelector('#store-pagination');
                const targetGrid = document.querySelector('#store-products-grid');
                const targetPager = document.querySelector('#store-pagination');

                if (grid && targetGrid) targetGrid.innerHTML = grid.innerHTML;
                if (pager && targetPager) targetPager.innerHTML = pager.innerHTML;

                window.history.pushState({}, '', url);
                document.getElementById('products')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            })
            .catch(() => {
                window.location.href = url;
            });
        });
    </script>
    <!-- Allow scripts -->
    @stack('scripts')
</body>
</html>
