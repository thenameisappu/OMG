export interface SubscriptionPlan {
  id: number;
  name: string;
  slug: string;
  tagline: string;
  description: string;
  frequency: string;
  deliveries_per_year: number;
  price_per_delivery: number;
  total_price: number;
  savings_percent: number;
  is_popular: boolean;
  features_list: string[];
  badge: string | null;
  color: string;
  lightColor: string;
  borderColor: string;
  accentColor: string;
  homeColor: string;
  homeBorder: string;
  image: string;
}

export const SUBSCRIPTION_PLANS_CACHE_KEY = 'omg_subscription_plans_cache_v1';

export const SUBSCRIPTION_FREQUENCY_INTERVAL_LABELS: Record<string, string> = {
  monthly: 'Every Month',
  quarterly: 'Every 3 Months',
  yearly: 'Once a Year',
};

const PLAN_THEME_PALETTE = [
  {
    color: 'from-emerald-400 to-teal-500',
    lightColor: 'bg-emerald-50',
    borderColor: 'border-emerald-200',
    accentColor: 'text-emerald-600',
    homeColor: 'from-emerald-500/20 to-teal-500/10',
    homeBorder: 'border-emerald-500/20',
  },
  {
    color: 'from-amber-400 to-orange-500',
    lightColor: 'bg-amber-50',
    borderColor: 'border-amber-300',
    accentColor: 'text-amber-600',
    homeColor: 'from-amber-500/20 to-orange-500/10',
    homeBorder: 'border-amber-400/40',
  },
  {
    color: 'from-rose-400 to-pink-600',
    lightColor: 'bg-rose-50',
    borderColor: 'border-rose-200',
    accentColor: 'text-rose-600',
    homeColor: 'from-rose-500/20 to-pink-500/10',
    homeBorder: 'border-rose-500/20',
  },
  {
    color: 'from-purple-400 to-indigo-500',
    lightColor: 'bg-purple-50',
    borderColor: 'border-purple-200',
    accentColor: 'text-purple-600',
    homeColor: 'from-purple-500/20 to-indigo-500/10',
    homeBorder: 'border-purple-500/20',
  },
];

export const DEFAULT_SUBSCRIPTION_PLANS: SubscriptionPlan[] = [
  {
    id: 1,
    name: 'Monthly Bloom',
    slug: 'monthly-bloom',
    tagline: 'Fresh joy, every month',
    description: '',
    frequency: 'monthly',
    deliveries_per_year: 12,
    price_per_delivery: 999,
    total_price: 11988,
    savings_percent: 0,
    is_popular: false,
    features_list: [
      '1 curated delivery per month',
      'Occasion-timed delivery',
      'Handpicked seasonal blooms',
      'Premium packaging & ribbon',
      'Digital occasion reminder',
      'Free delivery within Bangalore',
    ],
    badge: null,
    ...PLAN_THEME_PALETTE[0],
    image: 'https://images.unsplash.com/photo-1563241527-3004b7be0ffd?w=800&q=80',
  },
  {
    id: 2,
    name: 'Quarterly Celebration',
    slug: 'quarterly-celebration',
    tagline: 'Four grand moments a year',
    description: '',
    frequency: 'quarterly',
    deliveries_per_year: 4,
    price_per_delivery: 1799,
    total_price: 7196,
    savings_percent: 20,
    is_popular: true,
    features_list: [
      '1 premium delivery every quarter',
      'Larger luxury arrangements',
      'Seasonal exclusive hampers',
      'Personalized message card',
      'Photo delivery confirmation',
      'Free priority delivery',
    ],
    badge: 'Most Popular',
    ...PLAN_THEME_PALETTE[1],
    image: 'https://images.unsplash.com/photo-1549465220-1a8b9238cd48?w=800&q=80',
  },
  {
    id: 3,
    name: 'Annual Romance',
    slug: 'annual-romance',
    tagline: 'The grandest single gesture',
    description: '',
    frequency: 'yearly',
    deliveries_per_year: 1,
    price_per_delivery: 3999,
    total_price: 3999,
    savings_percent: 33,
    is_popular: false,
    features_list: [
      '1 grand annual delivery',
      'Bespoke signature arrangement',
      'Complimentary add-on upgrade',
      'Dedicated florist consultation',
      'Premium keepsake packaging',
      'Express same-day delivery option',
    ],
    badge: 'Best Value',
    ...PLAN_THEME_PALETTE[2],
    image: 'https://images.unsplash.com/photo-1526047932273-341f2a7631f9?w=800&q=80',
  },
];

/**
 * Normalizes backend or cached subscription plan objects into consistent UI data.
 */
export function normalizeSubscriptionPlans(rawPlans: any[]): SubscriptionPlan[] {
  return rawPlans.map((bp: any, idx: number) => {
    const defaultPlan = DEFAULT_SUBSCRIPTION_PLANS.find((dp) => dp.slug === bp.slug);
    const theme = defaultPlan || PLAN_THEME_PALETTE[idx % PLAN_THEME_PALETTE.length];
    const frequency = String(bp.frequency || defaultPlan?.frequency || 'monthly').toLowerCase();
    const savingsPercent = parseInt(bp.savings_percent, 10) || 0;
    const isPopular = Boolean(bp.is_popular);

    let badge: string | null = null;
    if (isPopular) {
      badge = 'Most Popular';
    } else if (defaultPlan?.badge && defaultPlan.badge !== 'Most Popular') {
      badge = defaultPlan.badge;
    } else if (frequency === 'yearly' && savingsPercent > 0) {
      badge = 'Best Value';
    }

    return {
      id: parseInt(bp.id, 10) || defaultPlan?.id || idx + 1,
      name: String(bp.name || defaultPlan?.name || ''),
      slug: String(bp.slug || defaultPlan?.slug || `plan-${idx + 1}`),
      tagline: bp.tagline || defaultPlan?.tagline || '',
      description: bp.description || defaultPlan?.description || '',
      frequency,
      deliveries_per_year: parseInt(bp.deliveries_per_year, 10) || defaultPlan?.deliveries_per_year || 12,
      price_per_delivery: parseFloat(bp.price_per_delivery) || 0,
      total_price: parseFloat(bp.total_price) || 0,
      savings_percent: savingsPercent,
      is_popular: isPopular,
      features_list: Array.isArray(bp.features_list) ? bp.features_list : (defaultPlan?.features_list ?? []),
      badge,
      color: bp.color || theme.color,
      lightColor: bp.lightColor || theme.lightColor,
      borderColor: bp.borderColor || theme.borderColor,
      accentColor: bp.accentColor || theme.accentColor,
      homeColor: bp.homeColor || theme.homeColor,
      homeBorder: bp.homeBorder || theme.homeBorder,
      image: bp.image || defaultPlan?.image || 'https://images.unsplash.com/photo-1561181286-d3fee7d55364?auto=format&fit=crop&w=600&q=80',
    };
  });
}

export function readCachedSubscriptionPlans(): SubscriptionPlan[] {
  if (typeof window === 'undefined') return DEFAULT_SUBSCRIPTION_PLANS;
  try {
    const raw = localStorage.getItem(SUBSCRIPTION_PLANS_CACHE_KEY);
    if (raw) {
      const parsed = JSON.parse(raw);
      if (Array.isArray(parsed) && parsed.length > 0) {
        return normalizeSubscriptionPlans(parsed);
      }
    }
  } catch {
    // Ignore invalid localStorage data
  }
  return DEFAULT_SUBSCRIPTION_PLANS;
}

export function writeCachedSubscriptionPlans(plans: SubscriptionPlan[]): void {
  if (typeof window === 'undefined') return;
  try {
    localStorage.setItem(SUBSCRIPTION_PLANS_CACHE_KEY, JSON.stringify(plans));
  } catch {
    // Ignore storage quota errors
  }
}
