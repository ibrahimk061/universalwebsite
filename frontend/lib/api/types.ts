/**
 * Response shapes of the Laravel API (docs/API_CONTRACT.md §2). Keep in step
 * with the backend; fields the storefront does not use are left out.
 */

export type TrackingConfig = { gtm_id: string | null; ga4_id: string | null; pixel_id: string | null };

export type Money = { amount: number; currency: string; formatted: string };

export type Image = { url: string; alt: string; width: number | null; height: number | null };

export type ProductCard = {
  id: number;
  slug: string;
  url: string;
  name: string;
  type: "simple" | "variable" | "bundle";
  image: (Image & { id?: number; variant_id?: number | null }) | null;
  /** sale_ends_at: soonest real end of a running sale (ISO, UTC), null when none is scheduled. */
  /** discount_percent: biggest saving among variants on sale, rounded down; null when none. */
  price: { min: Money; max: Money; regular_min: Money; on_sale: boolean; discount_percent?: number | null; sale_ends_at: string | null };
  availability: "in_stock" | "out_of_stock";
  brand: { name: string; slug: string } | null;
  /** From approved reviews only; null when there are none. */
  rating?: { average: number; count: number } | null;
};

export type MenuItem = { label: string; url: string; new_tab: boolean; children: MenuItem[] };
export type Menu = { title: string | null; style: string | null; items: MenuItem[] };
export type MenuLocation = "primary" | "top_bar" | "header_cta" | "mobile" | "footer_1" | "footer_2" | "footer_3";

export type Widget =
  | { type: "text"; data: { title: string | null; html: string | null } }
  | { type: "links"; data: { title: string | null; links: { label: string; url: string }[] } }
  | {
      type: "contact";
      data: { title: string | null; phone: string | null; email: string | null; address: string | null; hours: string | null };
    }
  | {
      type: "social";
      data: { title: string | null; look?: "outline" | "filled" } & Partial<Record<SocialNetwork, string | null>>;
    }
  | { type: "payment_icons"; data: { title: string | null; icons: string[] } }
  | {
      type: "app_links";
      data: { title: string | null; text: string | null; google_play: string | null; app_store: string | null };
    };
export type SocialNetwork = "facebook" | "instagram" | "youtube" | "tiktok" | "x" | "linkedin" | "pinterest" | "whatsapp";
export type WidgetArea = "footer_1" | "footer_2" | "footer_3" | "footer_4" | "footer_bottom";

export type Banner = {
  id: string;
  kind: "popup" | "top_bar";
  text: string | null;
  image: Image | null;
  mobile_image: Image | null;
  link: string | null;
  button_label: string | null;
  pages: "all" | "home";
  frequency: BannerFrequency;
  ends_at: string | null;
};
export type BannerFrequency = "every_visit" | "once_per_session" | "once_per_day" | "once";

export type ThemeColors = Record<
  "primary" | "secondary" | "accent" | "background" | "surface" | "text" | "muted" | "success" | "warning" | "danger",
  string
>;

export type DarkMode = "switch" | "auto" | "off";

export type Design = {
  colors: ThemeColors;
  fonts: { heading: string; body: string };
  radius: string;
  button_style: string;
  header_style: string;
  header_color: "light" | "primary" | "dark";
  header_sticky: boolean;
  footer_color?: "light" | "primary" | "dark";
  /** Storefront dark mode: "switch" (button, starts light), "auto" (button, starts like the device) or "off". */
  dark_mode?: DarkMode;
  /** Homepage title/description for search results, written by staff (null = store name / none). */
  home_seo?: { title: string | null; description: string | null };
  menu_style: string;
  footer_style: string;
  product_card_style: string;
  logo: Image | null;
  mobile_logo: Image | null;
  /** Optional logo for dark mode (light artwork on transparent). */
  logo_dark?: Image | null;
  favicon: Image | null;
};

export type Appearance = {
  preview: boolean;
  version: { id: number; published_at: string | null } | null;
  store: { name: string; currency: string; currency_symbol: string };
  theme: string;
  design: Design;
  custom_css: string | null;
  verification: Partial<Record<string, string>>;
  /** Public IDs of active tracking tools; with GTM on, GA4/Pixel run inside GTM and come back null. */
  tracking?: TrackingConfig;
  /** Online payment gateways staff switched on (cash on delivery is always offered). */
  payment_methods?: { key: OnlineGateway; label: string }[];
  menus: Partial<Record<MenuLocation, Menu>>;
  widgets: Partial<Record<WidgetArea, Widget[]>>;
  banners: Banner[];
};

type SectionBase = { id: string; title: string | null; variant: string; visible_on: "all" | "mobile" | "desktop" };
export type OfferBanner = { image: Image | null; heading: string | null; text: string | null; cta_label: string | null; link: string };

export type Tile = { image: Image | null; label: string | null; link: string | null };

export type Section = SectionBase &
  (
    | {
        type: "hero_slider";
        slides: { image: Image | null; mobile_image: Image | null; heading: string | null; text: string | null; cta_label: string | null; link: string | null }[];
        tiles: Tile[];
      }
    | { type: "image_banner"; image: Image | null; mobile_image: Image | null; link: string | null }
    | { type: "dual_promo"; tiles: Tile[] }
    | { type: "offer_banners"; items: OfferBanner[] }
    | { type: "marquee"; messages: string[]; link: string | null }
    | { type: "product_grid"; source: string; products: ProductCard[]; view_all_link: string | null; banner?: SideBanner | null }
    | {
        type: "promo_strip";
        highlight: string | null;
        highlight_note: string | null;
        heading: string;
        text: string | null;
        cta_label: string | null;
        link: string | null;
        image: Image | null;
      }
    | { type: "deal_countdown"; products: ProductCard[]; view_all_link: string | null }
    | { type: "category_showcase"; categories: { id: number; name: string; url: string; image: Image | null }[] }
    | { type: "category_tabs"; tabs: { id: number; name: string; url: string; products: ProductCard[] }[] }
    | { type: "brand_showcase"; brands: { id: number; name: string; link: string | null; logo: { url: string; alt: string } | null }[] }
    | { type: "service_cards"; cards: { icon: string; title: string; text: string | null }[] }
    | { type: "testimonials"; items: { name: string; location: string | null; quote: string }[] }
    | { type: "product_reviews"; reviews: (ProductReview & { product: { name: string; url: string; image: Image | null } })[] }
    | { type: "video"; url: string }
    | { type: "rich_text"; html: string }
    | { type: "faq"; items: { question: string; answer: string }[] }
  );

export type SectionType = Section["type"];

export type SideBanner = {
  image: Image | null;
  eyebrow: string | null;
  heading: string | null;
  text: string | null;
  cta_label: string | null;
  link: string | null;
  tone: "dark" | "light" | "primary";
};

// ---- Catalogue (docs/API_CONTRACT.md §2) ----

export type Crumb = { name: string; url: string };
export type Faq = { question: string; answer_html: string };
export type Seo = {
  title: string;
  description: string | null;
  canonical: string;
  robots: string;
  og_title: string | null;
  og_description: string | null;
  /** Meta keywords set by staff (products only). */
  keywords?: string[];
};

export type ResolvedPath =
  | { type: "category"; path: string; id: number }
  | { type: "product"; slug: string; id: number }
  | { type: "page"; slug: string; id: number }
  | { type: "redirect"; redirect_to: string; status: number };

export type ListingFilters = {
  brands: { slug: string; name: string }[];
  attributes: { slug: string; name: string; values: { slug: string; label: string }[] }[];
  price: { min: number | null; max: number | null };
};

export type PageMeta = { current_page: number; per_page: number; total: number; last_page: number };

export type CategoryDetail = {
  id: number;
  name: string;
  slug: string;
  path: string;
  url: string;
  depth: number;
  image: { url: string; alt: string } | null;
  breadcrumb: Crumb[];
  /** Visible sub-categories, in admin order. */
  children?: { name: string; url: string; image: Image | null }[];
  seo: Seo;
  content: {
    intro_html: string | null;
    bottom_html: string | null;
    price_table: { name: string; url: string; price: Money; availability: "in_stock" | "out_of_stock" }[] | null;
    faqs: Faq[];
  };
  filters: ListingFilters;
  products: ProductCard[];
  products_meta: PageMeta | null;
};

export type ProductImage = Image & { id: number; variant_id: number | null };

export type ProductVariant = {
  id: number;
  sku: string;
  options: Record<string, string>;
  label: string | null;
  price: Money;
  regular_price: Money;
  /** When this variant's running sale ends (ISO, UTC); null if not on sale or no end is set. */
  sale_ends_at: string | null;
  availability: "in_stock" | "out_of_stock";
  max_qty: number;
  image_id: number | null;
};

export type ProductDetail = Omit<ProductCard, "image"> & {
  image: ProductImage | null;
  short_description: string | null;
  description_html: string | null;
  key_features: string[];
  care_instructions: string | null;
  age_guidance: string | null;
  breadcrumb: Crumb[];
  images: ProductImage[];
  attributes: {
    slug: string;
    name: string;
    display: string;
    values: { slug: string; label: string; swatch?: string }[];
  }[];
  specifications: { name: string; value: string }[];
  /** Staff-written specification sections (FlowTech style). */
  specification_groups?: { title: string; rows: { name: string; value: string }[] }[];
  variants: ProductVariant[];
  vat: { rate: string; included_in_price: boolean };
  bundle_items: { product_name: string; variant_label: string | null; quantity: number }[] | null;
  seo: Seo;
  content: { intro_html: string | null; bottom_html: string | null; faqs: Faq[] };
  rating: { average: number; count: number } | null;
  /** Product page tabs; null hides the tab. page_url = the store-wide page the text came from. */
  tabs?: { shipping_return: ProductTab | null; warranty: ProductTab | null };
  related?: ProductCard[];
  /** Staff-chosen better alternatives. */
  upsells?: ProductCard[];
  /** Bought together at normal prices. variant_id is set when the product can be added without choosing options. */
  frequently_bought_together?: (ProductCard & { variant_id: number | null })[];
};

export type ProductTab = { html: string; page_url: string | null };

/** One approved review (GET /products/{slug}/reviews). */
export type ProductReview = {
  id: number;
  author: string;
  verified_buyer: boolean;
  rating: number;
  title: string | null;
  body: string;
  created_at: string;
};

export type ReviewSummary = { average: number | null; count: number; distribution: Record<"1" | "2" | "3" | "4" | "5", number> };

export type ReviewPage = { data: ProductReview[]; summary: ReviewSummary; meta: PageMeta };

export type ReviewableProduct = { id: number; name: string; url: string };

export type Paginated<T> = { data: T[]; meta: PageMeta & Record<string, unknown> };

export type SitemapData = {
  categories: { url: string; updated_at: string | null }[];
  products: { url: string; updated_at: string | null }[];
  pages: { url: string; updated_at: string | null }[];
  posts?: { url: string; updated_at: string | null }[];
};

export type ContentPage = {
  id: number;
  title: string;
  slug: string;
  url: string;
  body_html: string;
  updated_at: string | null;
  seo: Seo;
  faqs: { question: string; answer_html: string }[];
};

export type BlogCard = {
  id: number;
  title: string;
  slug: string;
  url: string;
  excerpt: string | null;
  author_name: string | null;
  image: Image | null;
  published_at: string | null;
  updated_at: string | null;
};

export type BlogPost = BlogCard & {
  body_html: string;
  reading_minutes: number;
  seo: Seo;
  faqs: { question: string; answer_html: string }[];
};

// ---- Cart, checkout, orders (docs/API_CONTRACT.md §3–5) ----

export type CartNotice = "price_changed" | "unavailable" | "quantity_over_limit";

export type CartItem = {
  id: number;
  variant_id: number;
  product_name: string;
  product_url: string;
  variant_label: string | null;
  sku: string;
  image: Image | null;
  quantity: number;
  unit_price: Money;
  line_total: Money;
  /** This line's share of the coupon discount (VAT is charged after it). */
  discount?: Money;
  vat_rate: string;
  availability: "in_stock" | "out_of_stock";
  max_qty: number;
  notices: CartNotice[];
};

export type Totals = { subtotal: Money; vat: Money; discount: Money; shipping: Money | null; total: Money };

export type ShippingOption = { id: number; type: string; title: string; cost: Money; selected?: boolean };

/** applied=false: kept on the cart but not applying now (message says why); checkout is refused until it's removed. */
export type CartCoupon = { code: string; applied: boolean; message: string | null; description: string | null; discount: Money; free_shipping: boolean };

export type Cart = {
  items: CartItem[];
  coupon: CartCoupon | null;
  totals: Totals;
  shipping_options: ShippingOption[] | null;
  valid_for_checkout: boolean;
  /** Staff-chosen suggestions for the products in the cart. */
  cross_sells?: ProductCard[];
};

export type OnlineGateway = "bkash" | "nagad";
export type PaymentPlan = "cod" | "advance" | "full";

/** Online payment state of an order (bKash/Nagad, owner 2027-01-02). */
export type OrderPayment = {
  plan: PaymentPlan;
  paid: Money;
  due: Money;
  can_pay: boolean;
  pay_amount: Money;
  payments: { gateway: string; amount: Money; status: "initiated" | "pending" | "paid" | "failed" | "cancelled"; trx_id: string | null; at: string }[];
};

export type ShippingArea = { district: string; police_stations: string[]; served: boolean };

export type OrderView = {
  reference: string;
  status: string;
  payment_status: string;
  fulfilment_status: string;
  payment_method: string;
  payment?: OrderPayment;
  /** Only in the placement answer of an online order: the gateway page, or why it could not start. */
  payment_redirect?: { url: string | null; error: string | null } | null;
  placed_at: string;
  can_cancel: boolean;
  coupon?: string | null;
  tracking?: { purchase_sent: boolean; event_id: string };
  customer: { name: string; phone: string };
  address: { district: string; police_station: string; address_line: string | null; landmark: string | null } | null;
  shipping: { title: string | null; cost: Money };
  items: { id?: number; product_name: string; variant_label: string | null; sku: string; quantity: number; unit_price: Money; line_total: Money; vat_rate: string; vat: Money }[];
  totals: Required<{ [K in keyof Totals]: Money }>;
  returns?: OrderReturns;
  timeline: { status: string; at: string | null }[];
  access_token?: string;
};

/** Returns (D-9): 7 days after delivery, staff approve, refunds recorded by staff. */
export type OrderReturns = {
  window_ends_at: string | null;
  can_request: boolean;
  /** order item id => quantity that can still be returned */
  returnable: Record<string, number>;
  reasons: { value: string; label: string }[];
  requests: {
    reference: string;
    status: "requested" | "approved" | "rejected" | "refunded";
    status_label: string;
    reason: string;
    items: { product_name: string; variant_label: string | null; quantity: number }[];
    rejection_reason: string | null;
    refund: { amount: Money; method: string; at: string | null } | null;
    created_at: string;
  }[];
};

export type ApiErrorEnvelope = { error: { code: string; message: string; fields?: Record<string, string[]>; details?: Record<string, unknown> } };

// ---- Customer account (docs/API_CONTRACT.md §7) ----

export type Customer = {
  id: number;
  name: string;
  phone: string;
  phone_verified: boolean;
  email: string | null;
  email_verified: boolean;
  created_at: string;
};

export type MyOrder = {
  reference: string;
  status: string;
  placed_at: string;
  item_count: number;
  total: Money;
  can_cancel: boolean;
};
