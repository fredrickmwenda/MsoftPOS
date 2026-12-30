    @php
        $footerCompanyName = setting('identity.name', config('app.name', 'Store'));
        $footerDescription = setting('identity.description', '');
        $footerEmail = setting('contact.email', '');
        $footerSupportEmail = setting('contact.support_email', '');
        $footerPhone = setting('contact.phone', '');
        $footerWhatsapp = setting('contact.whatsapp', $footerPhone);
        $footerLocations = array_filter([
            setting('address.location', ''),
            setting('address.location_two', ''),
        ]);
        $footerHours = setting('hours', []);
        $footerWhatsappNumber = preg_replace('/[^0-9]/', '', $footerWhatsapp);
        $footerWhatsappMessage = urlencode('Hello ' . $footerCompanyName . ', I would like to make an inquiry.');
    @endphp
    <footer class="store-footer">
        <div class="container footer-grid">
            <div>
                <h4>{{ $footerCompanyName }}</h4>
                @if($footerDescription)
                    <p>{{ $footerDescription }}</p>
                @endif
                @if($footerWhatsappNumber)
                    <a href="https://wa.me/{{ $footerWhatsappNumber }}?text={{ $footerWhatsappMessage }}" target="_blank" rel="noopener noreferrer" class="whatsapp-link">
                        Chat with us on WhatsApp
                    </a>
                @endif
            </div>
            <div>
            <div>
                <h4>SHOP</h4>
                <ul>
                    @php
                        // Fetch active categories, limit to 5 so it doesn't break the footer layout
                        $footerCategories = \App\Models\Category::where('is_active', true)
                            ->orderBy('name')
                            ->take(5)
                            ->get();
                    @endphp

                    @foreach($footerCategories as $category)
                        <!-- Generate the slug exactly like the controller does -->
                        <li>
                            <a href="{{ route('shop.index') }}?category={{ \Illuminate\Support\Str::slug($category->name) }}">
                                {{ $category->name }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
                        </div>
            <div>
                <h4>CONTACT US</h4>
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
                        <li><a href="tel:{{ preg_replace('/[^0-9+]/', '', $footerPhone) }}">{{ $footerPhone }}</a></li>
                    @endif
                    @if($footerEmail)
                        <li><a href="mailto:{{ $footerEmail }}">{{ $footerEmail }}</a></li>
                    @endif
                    @if($footerSupportEmail && $footerSupportEmail !== $footerEmail)
                        <li><a href="mailto:{{ $footerSupportEmail }}">{{ $footerSupportEmail }}</a></li>
                    @endif
                </ul>
            </div>
        </div>
        <div class="container footer-bottom">
            <span>© {{ date('Y') }} {{ $footerCompanyName }}. All rights reserved.</span>

        </div>
    </footer>
