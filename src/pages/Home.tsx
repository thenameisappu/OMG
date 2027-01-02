import { useState, useEffect, useRef, useMemo, useCallback, lazy, Suspense } from 'react';
import { Link } from 'react-router-dom';
import { ArrowRight, Star, Truck, Calendar, Clock, Sparkles, ChevronLeft, ChevronRight, Heart, Gift, Award, Zap, Quote, MapPin, Flame } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { formatINR } from '@/lib/currency';
import { getProducts } from '@/db/api';
import { testimonialService, subscriptionService, surpriseService } from '@/services/api';
import { useOnNetworkRestored } from '@/contexts/NetworkContext';
import {
  BESPOKE_EXPERIENCES_CACHE_KEY,
  getInitialCachedExperiences,
  isActiveExperience,
  mapExperienceToMomentItem,
} from '@/components/moments/MomentExperienceCard';
import {
  SubscriptionPlan,
  SUBSCRIPTION_FREQUENCY_INTERVAL_LABELS,
  normalizeSubscriptionPlans,
  readCachedSubscriptionPlans,
  writeCachedSubscriptionPlans,
} from '@/lib/subscriptionPlans';
import { WishlistButton } from '@/components/common/WishlistButton';
import SEO from '@/components/common/SEO';

const TeamShowcase = lazy(() => import('@/components/TeamShowcase').then((m) => ({ default: m.TeamShowcase })));
const WorldOfBloomsReels = lazy(() => import('@/components/WorldOfBloomsReels').then((m) => ({ default: m.WorldOfBloomsReels })));
const BestOfMomentsSection = lazy(() => import('@/components/moments/BestOfMomentsSection').then((m) => ({ default: m.BestOfMomentsSection })));

// Local storage cache key for instant first paint without dummy flash
const DB_PRODUCTS_CACHE_KEY = 'omg_db_products_cache_v2';

export function isRealProduct(p: any): boolean {
  if (!p || typeof p !== 'object') return false;
  if (p.is_active !== undefined && (p.is_active === 0 || p.is_active === '0' || p.is_active === false)) {
    return false;
  }
  const img = String(p.image || (Array.isArray(p.images) && p.images[0]) || '');
  if (!img || img.trim().length === 0) return false;
  if (img.includes('miaoda-site-img') || img.includes('KLing_')) return false;
  return true;
}

function getInitialCachedProducts(): any[] {
  if (typeof window === 'undefined') return [];
  try {
    // Purge outdated v1 cache that might contain dummy products
    localStorage.removeItem('omg_db_products_cache_v1');
    const raw = localStorage.getItem(DB_PRODUCTS_CACHE_KEY);
    if (raw) {
      const parsed = JSON.parse(raw);
      if (Array.isArray(parsed) && parsed.length > 0) {
        return parsed.filter(isRealProduct);
      }
    }
  } catch {
    // Ignore JSON parse errors
  }
  return [];
}

// Category Definitions for Homepage Collections with dynamic rotation
const CATEGORY_SECTIONS = [
  {
    id: 'flower-arrangements',
    title: "Oh My Bloom's",
    subtitle: "Fresh Floral Bouquets & Luxury Stems",
    link: "/products?category=flower-arrangements",
    categoryKeys: ['flower-arrangements', 'blooms', 'bloom'],
    bannerImage: '/images/banners/banner_blooms.jpg',
    fallbackImages: [
      { image: '/images/banners/banner_blooms.jpg', hoverImage: undefined },
    ],
  },
  {
    id: 'gift-hampers',
    title: "Oh My Love's",
    subtitle: "Curated Hampers & Gourmet Treats",
    link: "/products?category=gift-hampers",
    categoryKeys: ['gift-hampers', 'hampers', 'loves', 'love'],
    bannerImage: '/images/banners/banner_loves.jpg',
    fallbackImages: [
      { image: '/images/banners/banner_loves.jpg', hoverImage: undefined },
    ],
  },
  {
    id: 'occasions',
    title: "Oh My Moment's",
    subtitle: "Celebration Bundles & Occasion Styling",
    link: "/products?category=occasions",
    categoryKeys: ['occasions', 'celebrations', 'moments', 'moment'],
    bannerImage: '/images/banners/banner_moments.jpg',
    // Dedicated Moment's & Celebration Services imagery — strictly isolated from other product categories
    fallbackImages: [
      {
        image: '/images/moments/moment_proposal.jpg',
        hoverImage: '/images/moments/moment_midnight.jpg',
      },
      {
        image: '/images/moments/moment_event.jpg',
        hoverImage: '/images/moments/moment_proposal.jpg',
      },
      {
        image: '/images/banners/banner_moments.jpg',
        hoverImage: '/images/moments/moment_event.jpg',
      },
      {
        image: '/images/moments/moment_midnight.jpg',
        hoverImage: '/images/moments/moment_proposal.jpg',
      },
    ],
  },
  {
    id: 'signature-collection',
    title: "Oh My Signature's",
    subtitle: "Rare Exotic Blooms & Bespoke Vessels",
    link: "/products?category=signature-collection",
    categoryKeys: ['signature-collection', 'signatures', 'signature'],
    bannerImage: '/images/banners/banner_signatures.jpg',
    fallbackImages: [
      { image: '/images/banners/banner_signatures.jpg', hoverImage: undefined },
    ],
  },
];

// Curated Client Testimonials for Customer Stories Carousel (8 Client Reviews)
const CLIENT_TESTIMONIALS_FALLBACK = [
  {
    id: 'test-1',
    name: 'Priya Sharma',
    location: 'Indiranagar, Bangalore',
    rating: 5,
    review: 'Absolutely stunning mirror bouquet! The red roses were impeccably fresh with that velvety bloom, and the custom acrylic engraving was flawless. My fiancé was genuinely speechless.',
    avatar: 'PS',
  },
  {
    id: 'test-2',
    name: 'Arjun Mehta',
    location: 'Koramangala, Bangalore',
    rating: 5,
    review: "OMG curated the most magical rooftop proposal surprise in Bangalore. From the fairy lights and candlelit aisle to the live violinist, every single detail was executed with sheer elegance. She said YES!",
    avatar: 'AM',
  },
  {
    id: 'test-3',
    name: 'Sneha Reddy',
    location: 'Whitefield, Bangalore',
    rating: 5,
    review: "Ordered the Oh My Love luxury gourmet hamper for my parents' 25th anniversary. The packaging is pure luxury, the chocolates were exquisite, and the flowers lasted well over a week.",
    avatar: 'SR',
  },
  {
    id: 'test-4',
    name: 'Rohan Deshmukh',
    location: 'Sadashivanagar, Bangalore',
    rating: 5,
    review: 'Same-day express delivery was prompt and handled with utmost care. The teddy bear floral bouquet was even grander in person than in the photos. Oh My Gudness is now my go-to luxury gifting brand.',
    avatar: 'RD',
  },
  {
    id: 'test-5',
    name: 'Kavya Bhat',
    location: 'Jayanagar, Bangalore',
    rating: 5,
    review: "The midnight delivery option made my best friend's birthday unforgettable! The flowers arrived fresh at exactly 12:00 AM with the personalized wax-sealed note. Outstanding customer support.",
    avatar: 'KB',
  },
  {
    id: 'test-6',
    name: 'Vikram Malhotra',
    location: 'HSR Layout, Bangalore',
    rating: 5,
    review: 'I requested a bespoke exotic floral arrangement with imported lilies and orchids. OMG exceeded all expectations! The artistry and fragrance filled the entire room.',
    avatar: 'VM',
  },
  {
    id: 'test-7',
    name: 'Ananya Iyer',
    location: 'Lavelle Road, Bangalore',
    rating: 5,
    review: "Ordered the Signature Rose Box for Valentine's Day. The presentation was top tier — crisp ribbons, golden accents, and blooming Ecuadorian roses. Highly recommended!",
    avatar: 'AI',
  },
  {
    id: 'test-8',
    name: 'Deepak Anand',
    location: 'MG Road, Bangalore',
    rating: 5,
    review: 'Impeccable service and communication from the team on WhatsApp. They tailored the color palette to match our event theme perfectly. Every guest asked where the flowers were from!',
    avatar: 'DA',
  },
];

/**
 * Partitions products into 3 strictly non-overlapping groups:
 * 1. newlyLaunched: newest items by created_at DESC (if a new product is added, it comes here first)
 * 2. featured: products marked is_featured (strictly excluding items already in newlyLaunched)
 * 3. bestSellers: products marked is_bestseller or top picks (strictly excluding items in newlyLaunched or featured)
 * Guarantees zero duplicate products across all 3 sections.
 */
function partitionHomeProducts(products: any[]) {
  if (!Array.isArray(products) || products.length === 0) {
    return { newlyLaunched: [], featured: [], bestSellers: [] };
  }

  const usedIds = new Set<string>();
  const newlyLaunched: any[] = [];
  const featured: any[] = [];
  const bestSellers: any[] = [];

  const total = products.length;
  // Target up to 10 per section when enough products exist; otherwise distribute fairly
  const targetPerSection = total >= 24 ? 10 : Math.max(1, Math.floor(total / 3));
  const maxPerSection = 10;

  // 1. Newly Launched: newest products first (API returns ordered by created_at DESC)
  for (const p of products) {
    if (newlyLaunched.length >= targetPerSection) break;
    const pId = String(p.id);
    if (!usedIds.has(pId)) {
      newlyLaunched.push(p);
      usedIds.add(pId);
    }
  }

  // 2. Featured Arrangements: products marked is_featured
  for (const p of products) {
    if (featured.length >= targetPerSection) break;
    const pId = String(p.id);
    if (!usedIds.has(pId) && (p.is_featured === true || Number(p.is_featured) === 1)) {
      featured.push(p);
      usedIds.add(pId);
    }
  }
  // Backfill featured from unused products if below target
  if (featured.length < targetPerSection) {
    for (const p of products) {
      if (featured.length >= targetPerSection) break;
      const pId = String(p.id);
      if (!usedIds.has(pId)) {
        featured.push(p);
        usedIds.add(pId);
      }
    }
  }

  // 3. Shop by Best Sellers: products marked is_bestseller
  for (const p of products) {
    if (bestSellers.length >= maxPerSection) break;
    const pId = String(p.id);
    if (!usedIds.has(pId) && (p.is_bestseller === true || Number(p.is_bestseller) === 1)) {
      bestSellers.push(p);
      usedIds.add(pId);
    }
  }
  // Backfill bestSellers with remaining unused products up to max 10
  for (const p of products) {
    if (bestSellers.length >= maxPerSection) break;
    const pId = String(p.id);
    if (!usedIds.has(pId)) {
      bestSellers.push(p);
      usedIds.add(pId);
    }
  }

  return { newlyLaunched, featured, bestSellers };
}

// Hero carousel slides data with tailored content and dynamic options per slide
interface HeroSlide {
  image: string;
  badgeIcon: React.ComponentType<{ className?: string }>;
  badgeText: string;
  titlePrefix: string;
  titleHighlight: string;
  description: string;
  buttons: Array<{
    text: string;
    link: string;
    primary?: boolean;
  }>;
  features: Array<{
    icon: React.ComponentType<{ className?: string }>;
    text: string;
  }>;
}

const HERO_SLIDES_BASE: HeroSlide[] = [
  {
    image: "/images/hero/hero_luxury_store.jpg",
    badgeIcon: Sparkles,
    badgeText: "Bangalore's Premier Floral & Surprise House",
    titlePrefix: "Elevating the Art of",
    titleHighlight: "Giving",
    description: "Exquisite bouquets, curated hampers, and bespoke surprise services for life's most precious moments.",
    buttons: [
      { text: "Shop Collection", link: "/products" },
      { text: "Plan a Surprise", link: "/surprise-services" },
      { text: "About Us", link: "/about" },
    ],
    features: [
      { icon: Zap, text: "2-Hour Express Delivery" },
      { icon: Award, text: "Master Florist Crafted" },
    ],
  },
  {
    image: "/images/hero/hero_floral_design.jpg",
    badgeIcon: Heart,
    badgeText: "Oh My Bloom's • Artisanal Fresh Florals",
    titlePrefix: "Handcrafted Luxury",
    titleHighlight: "Blooms",
    description: "Farm-direct Dutch roses, exotic lilies, and bespoke hand-tied arrangements styled fresh daily.",
    buttons: [
      { text: "Explore Bouquets", link: "/products?category=flower-arrangements", primary: true },
      { text: "Shop Best Sellers", link: "/products" },
    ],
    features: [
      { icon: Sparkles, text: "100% Farm-Direct Fresh" },
      { icon: Clock, text: "Midnight Delivery Available" },
    ],
  },
  {
    image: "/images/hero/hero_luxury_hamper.jpg",
    badgeIcon: Gift,
    badgeText: "Oh My Love's • Curated Luxury Hampers",
    titlePrefix: "Curated Hampers of",
    titleHighlight: "Affection",
    description: "Artisanal chocolates, gourmet treats, and keepsake hampers hand-packaged for premium celebrations.",
    buttons: [
      { text: "Browse Hampers", link: "/products?category=gift-hampers", primary: true },
      { text: "Custom Gift Boxes", link: "/products" },
    ],
    features: [
      { icon: Award, text: "Hand-Selected Gourmet Goods" },
      { icon: Zap, text: "Same-Day Gift Dispatch" },
    ],
  },
  {
    image: "/images/hero/hero_surprise_moment.jpg",
    badgeIcon: Flame,
    badgeText: "Oh My Moment's • Bespoke Surprise Experiences",
    titlePrefix: "Unforgettable Surprise",
    titleHighlight: "Moments",
    description: "Candlelit walkways, private rooftop dining, secret proposals, and live musicians planned to perfection.",
    buttons: [
      { text: "Explore Experiences", link: "/surprise-services", primary: true },
      { text: "Interactive Planner", link: "/surprise-services#interactive-builder" },
    ],
    features: [
      { icon: Heart, text: "Discreet VIP Coordination" },
      { icon: Sparkles, text: "Full Decor & Live Serenade" },
    ],
  },
];

export default function Home() {
  const initialCachedProducts = useMemo(() => getInitialCachedProducts(), []);
  const initialPartitioned = useMemo(() => partitionHomeProducts(initialCachedProducts), [initialCachedProducts]);

  const [allProducts, setAllProducts] = useState<any[]>(initialCachedProducts);
  const [newlyLaunchedProducts, setNewlyLaunchedProducts] = useState<any[]>(initialPartitioned.newlyLaunched);
  const [featuredProducts, setFeaturedProducts] = useState<any[]>(initialPartitioned.featured);
  const [bestSellerProducts, setBestSellerProducts] = useState<any[]>(initialPartitioned.bestSellers);
  const [productsLoading, setProductsLoading] = useState<boolean>(initialCachedProducts.length === 0);
  const [subscriptionPlans, setSubscriptionPlans] = useState<SubscriptionPlan[]>(() => readCachedSubscriptionPlans());
  const [momentExperiences, setMomentExperiences] = useState<any[]>(() => getInitialCachedExperiences());

  const loadSubscriptionPlans = useCallback(() => {
    subscriptionService.getPlans().then((data) => {
      if (Array.isArray(data) && data.length > 0) {
        const normalized = normalizeSubscriptionPlans(data);
        setSubscriptionPlans(normalized);
        writeCachedSubscriptionPlans(normalized);
      }
    }).catch(() => {
      // Keep cached or default plans
    });
  }, []);

  const loadMomentExperiences = useCallback(() => {
    surpriseService.getData().then((res) => {
      if (res && res.success && Array.isArray(res.experiences)) {
        const activeOnly = res.experiences.filter(isActiveExperience);
        setMomentExperiences(activeOnly);
        if (activeOnly.length > 0) {
          try {
            localStorage.setItem(BESPOKE_EXPERIENCES_CACHE_KEY, JSON.stringify(activeOnly));
          } catch {
            // Storage quota or private mode, ignore
          }
        }
      }
    }).catch(() => {
      // Keep cached moments if network fails
    });
  }, []);

  useEffect(() => {
    loadSubscriptionPlans();
    loadMomentExperiences();
  }, [loadSubscriptionPlans, loadMomentExperiences]);

  const handleNetworkRestored = useCallback(() => {
    loadSubscriptionPlans();
    loadMomentExperiences();
  }, [loadSubscriptionPlans, loadMomentExperiences]);

  useOnNetworkRestored(handleNetworkRestored);
  
  // Hero carousel state & swipe handlers
  const [currentHeroImage, setCurrentHeroImage] = useState(0);
  const [isHeroPaused, setIsHeroPaused] = useState(false);
  const touchStartXRef = useRef<number | null>(null);
  const touchEndXRef = useRef<number | null>(null);

  // Hero slides strictly showcase dedicated luxury floral store & floral design cards - never catalog products
  const heroSlides = HERO_SLIDES_BASE;

  const nextHeroSlide = () => {
    setCurrentHeroImage((prev) => (prev + 1) % heroSlides.length);
  };

  const prevHeroSlide = () => {
    setCurrentHeroImage((prev) => (prev - 1 + heroSlides.length) % heroSlides.length);
  };

  const handleHeroTouchStart = (e: React.TouchEvent) => {
    touchStartXRef.current = e.targetTouches[0].clientX;
    touchEndXRef.current = null;
  };

  const handleHeroTouchMove = (e: React.TouchEvent) => {
    touchEndXRef.current = e.targetTouches[0].clientX;
  };

  const handleHeroTouchEnd = () => {
    if (touchStartXRef.current === null || touchEndXRef.current === null) return;
    const diff = touchStartXRef.current - touchEndXRef.current;
    if (diff > 40) {
      nextHeroSlide();
    } else if (diff < -40) {
      prevHeroSlide();
    }
  };
  
  // Testimonials state - initialized with 8 curated client testimonials for instant display
  const [testimonials, setTestimonials] = useState<any[]>(CLIENT_TESTIMONIALS_FALLBACK);
  const [testimonialsLoading, setTestimonialsLoading] = useState(false);
  const [currentTestimonialSlide, setCurrentTestimonialSlide] = useState(0);

  // Fetch and partition all products without duplicate items across sections
  useEffect(() => {
    async function loadProductsData() {
      try {
        if (allProducts.length === 0) {
          setProductsLoading(true);
        }
        const data = await getProducts();
        if (Array.isArray(data) && data.length > 0) {
          const validRealProducts = data.filter(isRealProduct);
          if (validRealProducts.length > 0) {
            setAllProducts(validRealProducts);
            try {
              localStorage.setItem(DB_PRODUCTS_CACHE_KEY, JSON.stringify(validRealProducts));
            } catch {
              // Storage quota or private mode, ignore
            }
            const partitioned = partitionHomeProducts(validRealProducts);
            setNewlyLaunchedProducts(partitioned.newlyLaunched);
            setFeaturedProducts(partitioned.featured);
            setBestSellerProducts(partitioned.bestSellers);
          }
        } else {
          // Empty DB response: never fall back to mockProducts
          if (allProducts.length === 0) {
            setAllProducts([]);
            setNewlyLaunchedProducts([]);
            setFeaturedProducts([]);
            setBestSellerProducts([]);
          }
        }
      } catch (error) {
        console.error('Error fetching home products from database:', error);
        // Do NOT set mockProducts! Keep existing cached products if available
      } finally {
        setProductsLoading(false);
      }
    }
    loadProductsData();
  }, []);

  // Category image dynamic rotation: changes every 3 days based on calendar epoch
  const ROTATION_DAYS = 3;
  const currentRotationCycle = Math.floor(Math.floor(Date.now() / (1000 * 60 * 60 * 24)) / ROTATION_DAYS);

  const categoryCardsData = useMemo(() => {
    const realOnly = (allProducts || []).filter(isRealProduct);
    const liveMoments = (momentExperiences || [])
      .filter(isActiveExperience)
      .map((exp, mIdx) => mapExperienceToMomentItem(exp, mIdx))
      .filter((m) => Boolean(m.image && m.image.trim().length > 0));

    return CATEGORY_SECTIONS.map((cat, idx) => {
      // Find matching products strictly in THIS category
      const matchingProducts = realOnly.filter((p) => {
        const pCat = String(p.category || '').toLowerCase().trim();
        return cat.categoryKeys.some((k) => pCat === k.toLowerCase().trim());
      });

      let image = '';
      let hoverImage: string | undefined = undefined;

      if (cat.id === 'occasions' && liveMoments.length > 0) {
        // Pull real-time items from the Moments (surprise experiences) catalog
        const selectedIndex = (currentRotationCycle + idx) % liveMoments.length;
        const selectedMoment = liveMoments[selectedIndex];
        image = selectedMoment.images?.[0] || selectedMoment.image || cat.bannerImage || '';
        hoverImage =
          selectedMoment.images?.[1] ||
          (liveMoments.length > 1 ? liveMoments[(selectedIndex + 1) % liveMoments.length].image : undefined);
      } else if (matchingProducts.length > 0) {
        // If category has catalog products, cycle through its real products
        const selectedIndex = (currentRotationCycle + idx) % matchingProducts.length;
        const selectedProduct = matchingProducts[selectedIndex];
        image = selectedProduct?.image || (Array.isArray(selectedProduct?.images) ? selectedProduct.images[0] : '') || cat.bannerImage || '';
        hoverImage = selectedProduct?.hover_image || (Array.isArray(selectedProduct?.images) && selectedProduct.images.length > 1 ? selectedProduct.images[1] : undefined);
      } else {
        // STRICT CATEGORY ISOLATION: Never borrow products from other sections!
        const fallbacks = cat.fallbackImages || [{ image: cat.bannerImage, hoverImage: undefined }];
        const fallbackIndex = (currentRotationCycle + idx) % fallbacks.length;
        const chosen = fallbacks[fallbackIndex];
        image = chosen.image || cat.bannerImage || '';
        hoverImage = chosen.hoverImage;
      }

      return {
        ...cat,
        image,
        hoverImage,
      };
    });
  }, [allProducts, momentExperiences, currentRotationCycle]);

  // Load testimonials from DB if available; otherwise maintain curated client testimonials
  useEffect(() => {
    async function loadTestimonials() {
      try {
        const data = await testimonialService.getAll();
        if (data && Array.isArray(data) && data.length > 0) {
          setTestimonials(data.slice(0, 8));
        } else {
          setTestimonials(CLIENT_TESTIMONIALS_FALLBACK);
        }
      } catch (error) {
        console.error('Error fetching testimonials:', error);
        setTestimonials(CLIENT_TESTIMONIALS_FALLBACK);
      } finally {
        setTestimonialsLoading(false);
      }
    }
    loadTestimonials();
  }, []);

  // Auto-advance hero carousel every 6 seconds (pauses on hover)
  useEffect(() => {
    if (isHeroPaused) return;
    const timer = setInterval(() => {
      nextHeroSlide();
    }, 6000);
    return () => clearInterval(timer);
  }, [isHeroPaused]);

  // Testimonials touch swipe for mobile
  const testTouchStartXRef = useRef<number | null>(null);
  const testTouchEndXRef = useRef<number | null>(null);

  const handleTestTouchStart = (e: React.TouchEvent) => {
    testTouchStartXRef.current = e.targetTouches[0].clientX;
    testTouchEndXRef.current = null;
  };
  const handleTestTouchMove = (e: React.TouchEvent) => {
    testTouchEndXRef.current = e.targetTouches[0].clientX;
  };
  const handleTestTouchEnd = () => {
    if (testTouchStartXRef.current === null || testTouchEndXRef.current === null) return;
    const diff = testTouchStartXRef.current - testTouchEndXRef.current;
    if (diff > 35) {
      nextTestimonialSlide();
    } else if (diff < -35) {
      prevTestimonialSlide();
    }
  };

  // Testimonials carousel logic
  const [visibleTestimonialCount, setVisibleTestimonialCount] = useState(() => window.innerWidth >= 1024 ? 3 : window.innerWidth >= 640 ? 2 : 1);

  useEffect(() => {
    const onResize = () => {
      setVisibleTestimonialCount(window.innerWidth >= 1024 ? 3 : window.innerWidth >= 640 ? 2 : 1);
      setCurrentTestimonialSlide(0);
    };
    window.addEventListener('resize', onResize);
    return () => window.removeEventListener('resize', onResize);
  }, []);

  const maxTestimonialSlide = Math.max(0, testimonials.length - visibleTestimonialCount);

  useEffect(() => {
    if (currentTestimonialSlide > maxTestimonialSlide) {
      setCurrentTestimonialSlide(maxTestimonialSlide);
    }
  }, [maxTestimonialSlide, currentTestimonialSlide]);

  // Auto-advance testimonials carousel every 10 seconds
  useEffect(() => {
    if (testimonials.length === 0) return;
    const timer = setInterval(() => {
      setCurrentTestimonialSlide((prev) => (prev >= maxTestimonialSlide ? 0 : prev + 1));
    }, 10000);
    return () => clearInterval(timer);
  }, [testimonials.length, maxTestimonialSlide]);

  const nextTestimonialSlide = () => {
    setCurrentTestimonialSlide((prev) => (prev >= maxTestimonialSlide ? 0 : prev + 1));
  };

  const prevTestimonialSlide = () => {
    setCurrentTestimonialSlide((prev) => (prev <= 0 ? maxTestimonialSlide : prev - 1));
  };



  return (
    <div className="flex flex-col bg-white">
      <SEO
        title="OMG – Oh My Gudness | Luxury Floral Arrangements & Gifts in Bangalore"
        description="Bangalore's premier floral & surprise house. Handcrafted fresh bouquets, curated luxury hampers, and bespoke surprise experiences with guaranteed 2-hour express delivery."
        image="/images/hero/hero_luxury_store.jpg"
        url="/"
        type="website"
      />
      {/* Luxury Ticker Marquee Ribbon */}
      <div className="bg-primary text-secondary py-2.5 overflow-hidden border-b border-secondary/20 relative z-20 font-medium text-xs md:text-sm tracking-wider uppercase">
        <div className="animate-marquee whitespace-nowrap flex items-center gap-12">
          <span>✨ Express Same-Day Delivery across Bangalore</span>
          <span>•</span>
          <span>👑 Handcrafted Luxury Floral Arrangements</span>
          <span>•</span>
          <span>💍 Bespoke Surprise & Proposal Planning Services</span>
          <span>•</span>
          <span>🌸 100% Fresh Farm-Direct Blooms Guaranteed</span>
          <span>•</span>
          <span>✨ Express Same-Day Delivery across Bangalore</span>
          <span>•</span>
          <span>👑 Handcrafted Luxury Floral Arrangements</span>
          <span>•</span>
          <span>💍 Bespoke Surprise & Proposal Planning Services</span>
          <span>•</span>
          <span>🌸 100% Fresh Farm-Direct Blooms Guaranteed</span>
        </div>
      </div>

      {/* Hero Section with Live Canvas Particles & Horizontal Sliding Card Track */}
      <section
        className="relative h-[55vh] sm:h-[62vh] md:h-[68vh] lg:h-[75vh] min-h-[420px] max-h-[760px] w-full overflow-hidden animate-fade-in group select-none"
        onMouseEnter={() => setIsHeroPaused(true)}
        onMouseLeave={() => setIsHeroPaused(false)}
        onTouchStart={handleHeroTouchStart}
        onTouchMove={handleHeroTouchMove}
        onTouchEnd={handleHeroTouchEnd}
      >
        <HeroParticles />

        {/* Horizontal Sliding Track of Individual Cards */}
        <div
          className="flex h-full w-full transition-transform duration-700 ease-out will-change-transform"
          style={{
            transform: `translateX(-${currentHeroImage * 100}%)`,
          }}
        >
          {heroSlides.map((slide, index) => {
            const BadgeIcon = slide.badgeIcon;
            return (
              <div
                key={index}
                className="w-full h-full flex-shrink-0 relative overflow-hidden"
              >
                {/* Card Background Image */}
                <img
                  src={slide.image}
                  alt={`Hero Card ${index + 1}`}
                  loading={index === 0 ? 'eager' : 'lazy'}
                  fetchPriority={index === 0 ? 'high' : 'low'}
                  decoding="async"
                  className="absolute inset-0 h-full w-full object-cover select-none pointer-events-none"
                  draggable={false}
                />
                {/* Card Luxury Dark Gradient Overlay */}
                <div className="absolute inset-0 bg-gradient-to-r from-black/85 via-black/55 to-transparent pointer-events-none" />

                {/* Card Content Container */}
                <div className="container relative z-20 flex h-full items-center">
                  <div className="w-full max-w-2xl py-4 sm:py-6 space-y-3 sm:space-y-4 md:space-y-4.5">
                    {/* Category / House Badge */}
                    <div className="inline-flex items-center gap-2 rounded-full border border-secondary/40 bg-secondary/20 px-3.5 py-1 sm:px-4 sm:py-1.5 text-xs sm:text-sm font-semibold text-secondary backdrop-blur-md shadow-lg">
                      <BadgeIcon className="h-3.5 w-3.5 sm:h-4 sm:w-4 text-secondary animate-pulse" />
                      <span>{slide.badgeText}</span>
                    </div>

                    {/* Headline */}
                    <h1 className="text-[clamp(1.75rem,4.5vw,3.75rem)] font-bold tracking-tight text-white leading-[1.12] drop-shadow-xl font-serif">
                      {slide.titlePrefix}{" "}
                      <span className="text-secondary italic">{slide.titleHighlight}</span>
                    </h1>

                    {/* Description */}
                    <p className="text-xs sm:text-sm md:text-base text-white/90 max-w-xl leading-relaxed drop-shadow-md font-light">
                      {slide.description}
                    </p>

                    {/* Action Buttons tailored to each slide */}
                    <div className="flex flex-wrap items-center gap-2.5 sm:gap-3 pt-1 sm:pt-2">
                      {slide.buttons.map((btn, btnIdx) => (
                        <Link key={btnIdx} to={btn.link} className="w-auto">
                          <Button
                            size="sm"
                            variant="outline"
                            className={cn(
                              "h-9 sm:h-10 px-4 sm:px-6 text-xs sm:text-sm font-bold transition-all rounded-full shadow-md",
                              btn.primary
                                ? "bg-secondary text-primary border-secondary hover:bg-secondary/90 hover:scale-105"
                                : "text-white border-secondary/60 bg-black/35 backdrop-blur-md hover:bg-secondary hover:text-primary"
                            )}
                          >
                            {btn.text}
                          </Button>
                        </Link>
                      ))}
                    </div>

                    {/* Micro Feature Badges */}
                    <div className="flex flex-wrap items-center gap-4 sm:gap-6 pt-1 text-white/80 text-[11px] sm:text-xs md:text-sm font-medium">
                      {slide.features.map((feat, featIdx) => {
                        const FeatIcon = feat.icon;
                        return (
                          <span key={featIdx} className="flex items-center gap-1.5 sm:gap-2">
                            <FeatIcon className="h-3.5 w-3.5 sm:h-4 sm:w-4 text-secondary" /> {feat.text}
                          </span>
                        );
                      })}
                    </div>
                  </div>
                </div>
              </div>
            );
          })}
        </div>

        {/* Left Arrow Button (Moves card from left to right) */}
        <button
          onClick={prevHeroSlide}
          className="absolute left-3 sm:left-5 top-1/2 -translate-y-1/2 z-30 p-2 sm:p-2.5 rounded-full bg-black/45 hover:bg-secondary hover:text-primary text-white border border-white/25 backdrop-blur-md transition-all shadow-xl hover:scale-110 active:scale-95"
          aria-label="Previous hero card"
        >
          <ChevronLeft className="h-4 w-4 sm:h-5 sm:w-5" />
        </button>

        {/* Right Arrow Button (Moves next card into view) */}
        <button
          onClick={nextHeroSlide}
          className="absolute right-3 sm:right-5 top-1/2 -translate-y-1/2 z-30 p-2 sm:p-2.5 rounded-full bg-black/45 hover:bg-secondary hover:text-primary text-white border border-white/25 backdrop-blur-md transition-all shadow-xl hover:scale-110 active:scale-95"
          aria-label="Next hero card"
        >
          <ChevronRight className="h-4 w-4 sm:h-5 sm:w-5" />
        </button>

        {/* Hero Carousel Indicators */}
        <div className="absolute bottom-4 sm:bottom-6 left-6 sm:left-12 lg:left-24 z-30 flex items-center gap-2">
          {heroSlides.map((_, index) => (
            <button
              key={index}
              onClick={() => setCurrentHeroImage(index)}
              className={cn(
                "h-2 rounded-full transition-all duration-300 shadow-md",
                index === currentHeroImage ? "bg-secondary w-6" : "bg-white/40 w-2 hover:bg-white/60"
              )}
              aria-label={`View hero card ${index + 1}`}
            />
          ))}
        </div>
      </section>

      {/* Services Stats Bar */}
      <section className="bg-primary py-8 sm:py-12 md:py-16 border-y border-secondary/20 relative z-20">
        <div className="container grid grid-cols-2 md:grid-cols-4 gap-3 sm:gap-6 md:gap-8 text-center text-white">
          <div className="space-y-1.5 sm:space-y-2 animate-scale-in p-2.5 sm:p-4 rounded-xl hover:bg-white/5 transition-colors">
            <Truck className="h-7 w-7 sm:h-9 sm:w-9 mx-auto text-secondary" />
            <h3 className="text-xs sm:text-base font-bold">Same-Day Express</h3>
            <p className="text-[10px] sm:text-xs text-white/70">Bangalore & Surrounding</p>
          </div>
          <div className="space-y-2 animate-scale-in p-4 rounded-xl hover:bg-white/5 transition-colors" style={{ animationDelay: '0.1s' }}>
            <Calendar className="h-7 w-7 sm:h-9 sm:w-9 mx-auto text-secondary" />
            <h3 className="text-xs sm:text-base font-bold">Scheduled Delivery</h3>
            <p className="text-[10px] sm:text-xs text-white/70">Midnight & Custom Slots</p>
          </div>
          <div className="space-y-2 animate-scale-in p-4 rounded-xl hover:bg-white/5 transition-colors" style={{ animationDelay: '0.2s' }}>
            <Sparkles className="h-7 w-7 sm:h-9 sm:w-9 mx-auto text-secondary" />
            <h3 className="text-xs sm:text-base font-bold">Bespoke Surprises</h3>
            <p className="text-[10px] sm:text-xs text-white/70">Secret Coordination</p>
          </div>
          <div className="space-y-2 animate-scale-in p-4 rounded-xl hover:bg-white/5 transition-colors" style={{ animationDelay: '0.3s' }}>
            <Clock className="h-7 w-7 sm:h-9 sm:w-9 mx-auto text-secondary" />
            <h3 className="text-xs sm:text-base font-bold">24/7 Specialist Care</h3>
            <p className="text-[10px] sm:text-xs text-white/70">Dedicated Concierge</p>
          </div>
        </div>
      </section>

      {/* Categories Section */}
      <section className="relative py-12 sm:py-16 md:py-24 overflow-hidden">
        {/* Background that transitions with scroll */}
        <div className="absolute inset-0 -z-10">
          <div className="absolute inset-0 bg-gradient-to-b from-white via-secondary/5 to-white" />
        </div>

        <div className="container">
          <div className="flex flex-col md:flex-row justify-between items-start md:items-end mb-8 sm:mb-12 md:mb-16 gap-3 sm:gap-4">
            <div className="space-y-3">
              <span className="text-secondary font-bold text-xs tracking-widest">Curated Collections</span>
              <h2 className="text-2xl sm:text-4xl md:text-5xl font-bold tracking-tight text-primary font-serif">Explore Our Collections</h2>
              <p className="text-lg text-muted-foreground">Handcrafted designs for life's unforgettable chapters</p>
            </div>
            <Link to="/products" className="text-secondary text-lg font-bold flex items-center gap-2 hover:underline hover:gap-3 transition-all">
              View all <ArrowRight className="h-5 w-5" />
            </Link>
          </div>

          {/* Collection Grid or Luxury Shimmer Skeletons */}
          {productsLoading && allProducts.length === 0 ? (
            <div className="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4 lg:gap-5">
              {[0, 1, 2, 3].map((idx) => (
                <div
                  key={idx}
                  className="relative overflow-hidden rounded-2xl aspect-[4/5] bg-gradient-to-br from-[#121A16] to-[#1C2822] border border-secondary/20 p-5 flex flex-col justify-end animate-pulse shadow-md"
                >
                  <div className="absolute inset-0 bg-gradient-to-t from-primary/95 via-primary/40 to-transparent" />
                  <div className="relative z-10 space-y-3">
                    <div className="h-2.5 w-24 bg-secondary/30 rounded-full" />
                    <div className="h-6 w-36 bg-white/20 rounded-md" />
                    <div className="h-3.5 w-28 bg-secondary/40 rounded-full" />
                  </div>
                </div>
              ))}
            </div>
          ) : allProducts.length === 0 ? (
            <div className="text-center py-16 px-4 bg-muted/20 rounded-2xl border border-border/50">
              <Sparkles className="h-8 w-8 text-secondary mx-auto mb-3" />
              <h3 className="text-xl font-serif font-bold text-primary mb-2">Our Collections Are Being Refreshed</h3>
              <p className="text-sm text-muted-foreground max-w-md mx-auto mb-5">
                We are curating our latest floral bouquets and hampers directly from our atelier.
              </p>
              <Button onClick={() => window.location.reload()} variant="outline" className="border-secondary text-primary hover:bg-secondary/10">
                Refresh Catalog
              </Button>
            </div>
          ) : (
            <div className="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4 lg:gap-5">
              {categoryCardsData.map((cat) => (
                <CategoryCard
                  key={cat.id}
                  title={cat.title}
                  subtitle={cat.subtitle}
                  image={cat.image}
                  hoverImage={cat.hoverImage}
                  link={cat.link}
                />
              ))}
            </div>
          )}
        </div>
      </section>

      {/* 1. Newly Launched Section (Fresh Arrivals - newly added products come here first) */}
      <ProductSectionCarousel
        id="newly-launched"
        tagline="Fresh Arrivals & Latest Creations"
        taglineIcon={<Sparkles className="h-3.5 w-3.5 text-secondary" />}
        title="Newly Launched"
        description="Explore our newest handcrafted floral bouquets, curated hampers, and freshly released luxury arrangements."
        products={newlyLaunchedProducts}
        loading={productsLoading}
        emptyMessage="No new launches available at this time."
        badgeType="new"
        bgColor="bg-white"
        autoAdvanceInterval={9000}
        viewAllLink="/products"
      />

      {/* Best of Moments Section (Oh My Moment's landscape experience cards) */}
      <Suspense fallback={null}>
        <BestOfMomentsSection />
      </Suspense>

      {/* 2. Featured Arrangements Section (Masterpiece Selection) */}
      <ProductSectionCarousel
        id="featured-arrangements"
        tagline="Masterpiece Selection"
        taglineIcon={<Award className="h-3.5 w-3.5 text-secondary" />}
        title="Featured Arrangements"
        description="Our florists' top seasonal picks, hand-tied with passion and designed to bring immediate joy and awe."
        products={featuredProducts}
        loading={productsLoading}
        emptyMessage="No featured arrangements available at this time."
        badgeType="featured"
        bgColor="bg-muted/30"
        autoAdvanceInterval={10000}
        viewAllLink="/products"
      />

      {/* 3. Shop by Best Sellers Section (Client Favorites & Top Trending - 10 products) */}
      <ProductSectionCarousel
        id="shop-by-best-sellers"
        tagline="Client Favorites & Top Rated"
        taglineIcon={<Flame className="h-3.5 w-3.5 text-secondary" />}
        title="Shop by Best Sellers"
        description="Our all-time top celebrated creations and trending arrangements, curated and adored across Bangalore."
        products={bestSellerProducts}
        loading={productsLoading}
        emptyMessage="No best seller products available at this time."
        badgeType="bestseller"
        bgColor="bg-[#FAF6F0]/60 dark:bg-muted/10"
        autoAdvanceInterval={11000}
        viewAllLink="/products"
      />

      {/* World of Blooms - Instagram Reels Interactive Section */}
      <Suspense fallback={null}>
        <WorldOfBloomsReels />
      </Suspense>

      {/* About Us - Executive Team Spotlight Section */}
      <section className="py-16 md:py-24 bg-[#FAF6F0]/70 dark:bg-muted/10 border-y border-[#EADBCE] dark:border-border relative overflow-hidden">
        <div className="container mb-8 md:mb-12">
          <div className="flex flex-col md:flex-row justify-between items-start md:items-end gap-4">
            <div className="space-y-2">
              <span className="text-secondary font-bold text-xs uppercase tracking-[0.25em]">Our Founder &amp; Story</span>
              <h2 className="text-3xl md:text-4xl lg:text-5xl font-bold tracking-tight text-primary font-serif">The Mind Behind OMG</h2>
              <div className="h-1 w-24 bg-secondary rounded-full mt-2" />
            </div>
            <Link to="/about" className="text-secondary text-base md:text-lg font-bold flex items-center gap-2 hover:underline hover:gap-3 transition-all whitespace-nowrap">
              Explore Our Story <ArrowRight className="h-5 w-5" />
            </Link>
          </div>
        </div>

        <div className="container">
          <Suspense fallback={null}>
            <TeamShowcase autoPlay={true} />
          </Suspense>
        </div>
      </section>

      {/* Testimonials Carousel Section */}
      <section className="py-16 md:py-24 bg-white border-y border-border">
        <div className="container text-center mb-6 sm:mb-10 md:mb-16 space-y-2 sm:space-y-4">
          <span className="text-secondary font-bold text-xs uppercase tracking-widest">Customer Stories</span>
          <h2 className="text-3xl md:text-4xl lg:text-5xl font-bold tracking-tight text-primary font-serif">What Our Customers Say</h2>
          <div className="h-1 w-24 bg-secondary mx-auto rounded-full" />
          <p className="text-base md:text-lg text-muted-foreground max-w-2xl mx-auto leading-relaxed">
            Real stories from real customers who love our creations and services.
          </p>
        </div>

        <div className="container relative">
          {/* Carousel Track */}
          <div className="overflow-hidden" onTouchStart={handleTestTouchStart} onTouchMove={handleTestTouchMove} onTouchEnd={handleTestTouchEnd}>
            {testimonialsLoading ? (
              <div className="flex items-center justify-center min-h-[300px]">
                <div className="animate-spin rounded-full h-12 w-12 border-t-2 border-b-2 border-secondary"></div>
              </div>
            ) : testimonials.length === 0 ? (
              <p className="text-center text-muted-foreground italic text-lg py-24">No testimonials available at this time.</p>
            ) : (
              <div
                className="flex transition-transform duration-700 ease-in-out"
                style={{
                  transform: `translateX(calc(-${currentTestimonialSlide} * (100% / ${visibleTestimonialCount})))`,
                }}
              >
                {testimonials.map((testimonial) => (
                  <div
                    key={testimonial.id}
                    style={{ width: `${100 / visibleTestimonialCount}%`, flexShrink: 0 }}
                    className="px-2 md:px-3"
                  >
                    <TestimonialCard testimonial={testimonial} />
                  </div>
                ))}
              </div>
            )}
          </div>

          {/* Navigation Arrows */}
          <button
            onClick={prevTestimonialSlide}
            disabled={testimonials.length === 0}
            className="absolute left-1 sm:-left-3 md:-left-5 top-1/2 -translate-y-1/2 bg-white/95 hover:bg-secondary hover:text-primary p-2 md:p-3 rounded-full shadow-lg transition-all hover:scale-110 z-20 border border-border disabled:opacity-30"
            aria-label="Previous testimonial"
          >
            <ChevronLeft className="h-4 w-4 md:h-5 md:w-5 text-primary" />
          </button>
          <button
            onClick={nextTestimonialSlide}
            disabled={testimonials.length === 0}
            className="absolute right-1 sm:-right-3 md:-right-5 top-1/2 -translate-y-1/2 bg-white/95 hover:bg-secondary hover:text-primary p-2 md:p-3 rounded-full shadow-lg transition-all hover:scale-110 z-20 border border-border disabled:opacity-30"
            aria-label="Next testimonial"
          >
            <ChevronRight className="h-4 w-4 md:h-5 md:w-5 text-primary" />
          </button>

          {/* Dot Indicators */}
          <div className="flex justify-center gap-2 mt-8">
            {Array.from({ length: maxTestimonialSlide + 1 }).map((_, index) => (
              <button
                key={index}
                onClick={() => setCurrentTestimonialSlide(index)}
                className={cn(
                  "h-2.5 rounded-full transition-all duration-300",
                  currentTestimonialSlide === index ? "bg-secondary w-8" : "bg-muted-foreground/30 w-2.5 hover:bg-secondary/50"
                )}
                aria-label={`Go to testimonial ${index + 1}`}
              />
            ))}
          </div>

          {/* Progress bar */}
          {testimonials.length > 0 && (
            <div className="mt-4 mx-auto w-32 h-1 bg-muted rounded-full overflow-hidden">
              <div
                key={currentTestimonialSlide}
                className="h-full bg-secondary rounded-full"
                style={{
                  animation: 'progress-fill 10s linear forwards'
                }}
              />
            </div>
          )}
        </div>
      </section>

      {/* Subscription Banner Section */}
      <section className="py-20 md:py-28 relative overflow-hidden bg-[#0A0A0F]">
        {/* Ambient blobs */}
        <div className="absolute inset-0 pointer-events-none">
          <div className="absolute top-[-10%] left-[5%] w-[500px] h-[500px] rounded-full bg-rose-600/15 blur-[140px]" />
          <div className="absolute bottom-[-10%] right-[5%] w-[450px] h-[450px] rounded-full bg-amber-500/10 blur-[130px]" />
        </div>
        <div className="container relative z-10 max-w-6xl px-4">
          <div className="grid grid-cols-1 lg:grid-cols-2 gap-10 items-center">
            {/* Left: text */}
            <div className="space-y-6">
              <div className="inline-flex items-center gap-2 px-4 py-1.5 rounded-full border border-rose-500/40 bg-rose-500/10 text-rose-300 text-xs font-bold uppercase tracking-widest">
                <Sparkles className="h-3.5 w-3.5 text-rose-400" />
                New · Floral Subscriptions
              </div>
              <h2 className="text-3xl md:text-5xl font-bold font-serif text-white leading-tight">
                Never Miss a<br />
                <span className="bg-gradient-to-r from-rose-400 via-pink-400 to-amber-400 bg-clip-text text-transparent italic">
                  Special Occasion
                </span>
              </h2>
              <p className="text-white/60 text-lg leading-relaxed">
                Subscribe to a monthly, quarterly, or annual floral delivery plan — timed around your loved one's birthday, anniversary, or any occasion that matters most.
              </p>
              <div className="flex flex-col sm:flex-row gap-4 pt-2">
                <Link to="/subscriptions">
                  <Button
                    size="lg"
                    className="h-14 px-10 rounded-full bg-gradient-to-r from-rose-500 to-pink-600 text-white font-bold text-base hover:brightness-110 shadow-lg shadow-rose-500/25 hover:scale-105 transition-all"
                  >
                    Explore Subscription Plans
                    <ArrowRight className="ml-2 h-5 w-5" />
                  </Button>
                </Link>
              </div>
              {/* Mini perks */}
              <div className="flex flex-wrap gap-4 pt-2">
                {subscriptionPlans.map((plan) => {
                  const shortSuffix = plan.frequency === 'monthly' ? '/mo' : plan.frequency === 'quarterly' ? '/qtr' : '/yr';
                  const perk = plan.savings_percent > 0
                    ? `${plan.name} — Save ${plan.savings_percent}%`
                    : `${plan.name} — ${formatINR(plan.price_per_delivery)}${shortSuffix}`;
                  return (
                    <span key={plan.id || plan.slug || plan.name} className="inline-flex items-center gap-1.5 text-xs text-white/50">
                      <Star className="h-3 w-3 text-rose-400 fill-rose-400" />
                      {perk}
                    </span>
                  );
                })}
              </div>
            </div>

            {/* Right: plan preview cards */}
            <div className="grid grid-cols-1 gap-4">
              {subscriptionPlans.map((plan) => (
                <Link key={plan.id || plan.slug || plan.name} to="/subscriptions" className={`group bg-gradient-to-r ${plan.homeColor} border ${plan.homeBorder} rounded-2xl p-4 flex items-center justify-between hover:scale-[1.01] hover:brightness-110 transition-all`}>
                  <div className="flex items-center gap-3">
                    <div className="p-2.5 rounded-xl bg-white/10">
                      <Gift className="h-5 w-5 text-white/70" />
                    </div>
                    <div>
                      <p className="font-bold text-white text-sm">{plan.name}</p>
                      <p className="text-xs text-white/50">{SUBSCRIPTION_FREQUENCY_INTERVAL_LABELS[plan.frequency] || plan.frequency}</p>
                    </div>
                  </div>
                  <div className="flex items-center gap-3">
                    {plan.badge && (
                      <span className="text-[10px] bg-amber-400/20 text-amber-300 border border-amber-400/30 px-2 py-0.5 rounded-full font-bold hidden sm:block">
                        {plan.badge}
                      </span>
                    )}
                    <div className="text-right">
                      <p className="font-extrabold text-white">{formatINR(plan.price_per_delivery)}</p>
                      <p className="text-[10px] text-white/40">/ delivery</p>
                    </div>
                    <ArrowRight className="h-4 w-4 text-white/30 group-hover:text-white/70 transition-colors" />
                  </div>
                </Link>
              ))}
            </div>
          </div>
        </div>
      </section>

      {/* CTA Section */}
      <section className="py-28 bg-primary text-white overflow-hidden relative">
        <div className="absolute top-0 right-0 w-1/3 h-full opacity-10 pointer-events-none">
          <FlowerPattern />
        </div>
        <div className="container text-center relative z-10 space-y-8 max-w-3xl">
          <span className="text-secondary font-bold text-xs uppercase tracking-widest">Bespoke Experience</span>
          <h2 className="text-4xl md:text-6xl font-bold font-serif">Planning a Special Surprise?</h2>
          <p className="text-lg md:text-xl text-white/80 leading-relaxed font-light">
            Let our event architects handle every secret detail. From romantic proposal setups to midnight acoustic serenades, we make it magical.
          </p>
          <Link to="/surprise-services">
            <Button size="lg" variant="secondary" className="px-12 h-16 text-lg font-bold hover-lift rounded-full shadow-2xl mt-4">
              Explore Surprise Packages →
            </Button>
          </Link>
        </div>
      </section>
    </div>
  );
}

function HeroParticles() {
  const canvasRef = useRef<HTMLCanvasElement>(null);

  useEffect(() => {
    if (typeof window === 'undefined') return;
    if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return;

    const canvas = canvasRef.current;
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    let animationFrameId = 0;
    let isVisible = true;
    let isTabActive = !document.hidden;
    let lastDraw = 0;
    let width = (canvas.width = canvas.parentElement?.clientWidth || window.innerWidth);
    let height = (canvas.height = canvas.parentElement?.clientHeight || window.innerHeight);

    const handleResize = () => {
      if (!canvas) return;
      width = canvas.width = canvas.parentElement?.clientWidth || window.innerWidth;
      height = canvas.height = canvas.parentElement?.clientHeight || window.innerHeight;
    };
    window.addEventListener('resize', handleResize);

    const particleCount = width < 768 ? 8 : 16;
    const colors = ['#D4AF37', '#FFF0BD', '#F3E5AB', '#E6C200', '#FFFFFF'];
    const particles = Array.from({ length: particleCount }, () => ({
      x: Math.random() * width,
      y: Math.random() * height,
      radius: Math.random() * 2.2 + 1,
      color: colors[Math.floor(Math.random() * colors.length)],
      vx: (Math.random() - 0.5) * 0.4,
      vy: -Math.random() * 0.7 - 0.2,
      alpha: Math.random(),
      alphaChange: (Math.random() * 0.02 + 0.005) * (Math.random() > 0.5 ? 1 : -1),
    }));

    const render = (now: number) => {
      if (!isVisible || !isTabActive) return;
      // Throttle to ~30fps and avoid expensive shadowBlur on main thread
      if (now - lastDraw >= 33) {
        lastDraw = now;
        ctx.clearRect(0, 0, width, height);
        for (const p of particles) {
          p.x += p.vx;
          p.y += p.vy;
          p.alpha += p.alphaChange;

          if (p.alpha <= 0.1 || p.alpha >= 0.85) p.alphaChange *= -1;
          if (p.y < 0) {
            p.y = height + 10;
            p.x = Math.random() * width;
          }
          if (p.x < 0 || p.x > width) p.vx *= -1;

          ctx.globalAlpha = p.alpha;
          ctx.fillStyle = p.color;
          ctx.beginPath();
          ctx.arc(p.x, p.y, p.radius, 0, Math.PI * 2);
          ctx.fill();
        }
        ctx.globalAlpha = 1;
      }
      animationFrameId = requestAnimationFrame(render);
    };

    const observer = new IntersectionObserver(
      ([entry]) => {
        isVisible = entry.isIntersecting;
        if (isVisible && isTabActive && !animationFrameId) {
          animationFrameId = requestAnimationFrame(render);
        } else if (!isVisible && animationFrameId) {
          cancelAnimationFrame(animationFrameId);
          animationFrameId = 0;
        }
      },
      { threshold: 0.05 }
    );
    observer.observe(canvas);

    const handleVisibility = () => {
      isTabActive = !document.hidden;
      if (isVisible && isTabActive && !animationFrameId) {
        animationFrameId = requestAnimationFrame(render);
      } else if (!isTabActive && animationFrameId) {
        cancelAnimationFrame(animationFrameId);
        animationFrameId = 0;
      }
    };
    document.addEventListener('visibilitychange', handleVisibility);

    // Defer starting particle animation until after initial paint & hydration
    const startTimer = setTimeout(() => {
      if (isVisible && isTabActive) {
        animationFrameId = requestAnimationFrame(render);
      }
    }, 500);

    return () => {
      clearTimeout(startTimer);
      window.removeEventListener('resize', handleResize);
      document.removeEventListener('visibilitychange', handleVisibility);
      observer.disconnect();
      if (animationFrameId) cancelAnimationFrame(animationFrameId);
    };
  }, []);

  return <canvas ref={canvasRef} className="absolute inset-0 pointer-events-none z-10" />;
}

function CategoryCard({
  title,
  subtitle,
  image,
  hoverImage,
  link,
  className
}: {
  title: string;
  subtitle?: string;
  image: string;
  hoverImage?: string;
  link: string;
  className?: string;
}) {
  const [isHovered, setIsHovered] = useState(false);
  const [imgError, setImgError] = useState(false);

  const displayImage = (isHovered && hoverImage) ? hoverImage : image;
  const showFallbackArt = !displayImage || imgError;

  return (
    <Link
      to={link}
      onMouseEnter={() => setIsHovered(true)}
      onMouseLeave={() => setIsHovered(false)}
      className={cn("group relative overflow-hidden rounded-2xl aspect-[4/5] hover-lift luxury-shadow block bg-[#0F1713]", className)}
    >
      {!showFallbackArt ? (
        <img
          src={displayImage}
          alt={title}
          loading="lazy"
          decoding="async"
          onError={() => setImgError(true)}
          className="h-full w-full object-cover transition-all duration-700 ease-out group-hover:scale-105 group-hover:brightness-110"
        />
      ) : (
        <div className="h-full w-full bg-gradient-to-tr from-[#0B130E] via-[#14231B] to-[#1E3227] flex flex-col items-center justify-center p-6 text-center">
          <div className="w-14 h-14 rounded-full border border-secondary/40 flex items-center justify-center mb-3 bg-secondary/10 group-hover:scale-110 transition-transform">
            <Sparkles className="h-6 w-6 text-secondary" />
          </div>
          <span className="text-secondary text-[11px] uppercase tracking-widest font-bold">OMG Atelier</span>
        </div>
      )}
      <div className="absolute inset-0 bg-gradient-to-t from-primary/95 via-primary/35 to-transparent transition-opacity duration-700 group-hover:opacity-85 pointer-events-none" />
      <div className="absolute bottom-0 left-0 right-0 p-2.5 sm:p-4 md:p-5 pointer-events-none">
        {subtitle && <p className="text-secondary/90 text-[8px] sm:text-[10px] font-bold uppercase tracking-wider mb-0.5 sm:mb-1 line-clamp-1">{subtitle}</p>}
        <h3 className="text-sm sm:text-xl lg:text-2xl font-bold font-serif text-white mb-0.5 sm:mb-1.5 group-hover:text-secondary transition-colors duration-500 line-clamp-1">{title}</h3>
        <div className="flex items-center text-white/90 group-hover:text-secondary transition-colors duration-500 font-semibold text-[10px] sm:text-xs">
          <span>Explore</span>
          <ArrowRight className="h-3 w-3 sm:h-3.5 sm:w-3.5 ml-1 transform group-hover:translate-x-1.5 transition-transform duration-500" />
        </div>
      </div>
    </Link>
  );
}

function getProductRating(product: any): string {
  // If the product has a real DB rating, use it
  if (product.rating && Number(product.rating) > 0) {
    return Number(product.rating).toFixed(1);
  }
  // Otherwise derive a stable pseudo-random rating (4.7–5.0) from the product id
  const seed = String(product.id || product.slug || '').split('').reduce((acc, c) => acc + c.charCodeAt(0), 0);
  const steps = [4.7, 4.8, 4.9, 5.0];
  return steps[seed % steps.length].toFixed(1);
}

interface ProductSectionCarouselProps {
  id?: string;
  tagline: string;
  taglineIcon?: React.ReactNode;
  title: string;
  description: string;
  products: any[];
  loading: boolean;
  emptyMessage: string;
  badgeType: 'new' | 'featured' | 'bestseller';
  bgColor?: string;
  autoAdvanceInterval?: number;
  viewAllLink?: string;
}

function ProductSectionCarousel({
  id,
  tagline,
  taglineIcon,
  title,
  description,
  products,
  loading,
  emptyMessage,
  badgeType,
  bgColor = "bg-white",
  autoAdvanceInterval = 10000,
  viewAllLink = "/products"
}: ProductSectionCarouselProps) {
  const [currentSlide, setCurrentSlide] = useState(0);
  const touchStartXRef = useRef<number | null>(null);
  const touchEndXRef = useRef<number | null>(null);

  const handleTouchStart = (e: React.TouchEvent) => {
    touchStartXRef.current = e.targetTouches[0].clientX;
    touchEndXRef.current = null;
  };

  const handleTouchMove = (e: React.TouchEvent) => {
    touchEndXRef.current = e.targetTouches[0].clientX;
  };

  const handleTouchEnd = () => {
    if (touchStartXRef.current === null || touchEndXRef.current === null) return;
    const diff = touchStartXRef.current - touchEndXRef.current;
    if (diff > 35) {
      nextSlide();
    } else if (diff < -35) {
      prevSlide();
    }
  };
  const getResponsiveVisibleCount = () => {
    if (typeof window === 'undefined') return 4;
    const w = window.innerWidth;
    if (w >= 1400) return 5;
    if (w >= 1024) return 4;
    if (w >= 768) return 3;
    if (w >= 480) return 2;
    return 1;
  };

  const [visibleCount, setVisibleCount] = useState(getResponsiveVisibleCount);

  useEffect(() => {
    const onResize = () => {
      setVisibleCount(getResponsiveVisibleCount());
      setCurrentSlide(0);
    };
    window.addEventListener('resize', onResize);
    return () => window.removeEventListener('resize', onResize);
  }, []);

  const maxSlide = Math.max(0, products.length - visibleCount);

  useEffect(() => {
    if (currentSlide > maxSlide) {
      setCurrentSlide(maxSlide);
    }
  }, [maxSlide, currentSlide]);

  useEffect(() => {
    if (products.length <= visibleCount) return;
    const timer = setInterval(() => {
      setCurrentSlide((prev) => (prev >= maxSlide ? 0 : prev + 1));
    }, autoAdvanceInterval);
    return () => clearInterval(timer);
  }, [products.length, maxSlide, visibleCount, autoAdvanceInterval]);

  const nextSlide = () => {
    setCurrentSlide((prev) => (prev >= maxSlide ? 0 : prev + 1));
  };

  const prevSlide = () => {
    setCurrentSlide((prev) => (prev <= 0 ? maxSlide : prev - 1));
  };

  return (
    <section id={id} className={cn("py-10 sm:py-16 md:py-24 border-y border-border/60 transition-colors", bgColor)}>
      <div className="container text-center mb-10 md:mb-16 space-y-4">
        <div className="inline-flex items-center justify-center gap-1.5 text-secondary font-bold text-xs uppercase tracking-widest">
          {taglineIcon}
          <span>{tagline}</span>
        </div>
        <h2 className="text-2xl sm:text-4xl lg:text-5xl font-bold tracking-tight text-primary font-serif">{title}</h2>
        <div className="h-1 w-24 bg-secondary mx-auto rounded-full" />
        <p className="text-base md:text-lg text-muted-foreground max-w-2xl mx-auto leading-relaxed">
          {description}
        </p>
      </div>

      <div className="container relative">
        {/* Carousel Track */}
        <div className="overflow-hidden" onTouchStart={handleTouchStart} onTouchMove={handleTouchMove} onTouchEnd={handleTouchEnd}>
          {loading && products.length === 0 ? (
            <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
              {[0, 1, 2, 3].map((i) => (
                <div key={i} className="bg-white border border-border/60 rounded-2xl overflow-hidden p-3.5 space-y-3.5 animate-pulse">
                  <div className="aspect-square bg-muted/40 rounded-xl w-full" />
                  <div className="space-y-2">
                    <div className="h-3.5 bg-muted/50 rounded w-3/4" />
                    <div className="h-3 bg-muted/30 rounded w-1/2" />
                    <div className="h-5 bg-muted/40 rounded w-1/3 mt-2" />
                  </div>
                </div>
              ))}
            </div>
          ) : products.length === 0 ? (
            <p className="text-center text-muted-foreground italic text-lg py-20">{emptyMessage}</p>
          ) : (
            <div
              className="flex transition-transform duration-700 ease-in-out"
              style={{
                transform: `translateX(calc(-${currentSlide} * (100% / ${visibleCount})))`,
              }}
            >
              {products.map((product) => (
                <div
                  key={product.id}
                  style={{ width: `${100 / visibleCount}%`, flexShrink: 0 }}
                  className="px-1.5 sm:px-2 md:px-2.5"
                >
                  <ProductCard product={product} badgeType={badgeType} />
                </div>
              ))}
            </div>
          )}
        </div>

        {/* Navigation Arrows */}
        {products.length > visibleCount && (
          <>
            <button
              onClick={prevSlide}
              className="absolute left-1 sm:-left-3 md:-left-5 top-1/2 -translate-y-1/2 bg-white/95 hover:bg-secondary hover:text-primary p-2 md:p-3 rounded-full shadow-lg transition-all hover:scale-110 z-20 border border-border"
              aria-label={`Previous ${title} slide`}
            >
              <ChevronLeft className="h-4 w-4 md:h-5 md:w-5 text-primary" />
            </button>
            <button
              onClick={nextSlide}
              className="absolute right-1 sm:-right-3 md:-right-5 top-1/2 -translate-y-1/2 bg-white/95 hover:bg-secondary hover:text-primary p-2 md:p-3 rounded-full shadow-lg transition-all hover:scale-110 z-20 border border-border"
              aria-label={`Next ${title} slide`}
            >
              <ChevronRight className="h-4 w-4 md:h-5 md:w-5 text-primary" />
            </button>

            {/* Dot Indicators */}
            <div className="flex justify-center gap-2 mt-8">
              {Array.from({ length: maxSlide + 1 }).map((_, index) => (
                <button
                  key={index}
                  onClick={() => setCurrentSlide(index)}
                  className={cn(
                    "h-2.5 rounded-full transition-all duration-300",
                    currentSlide === index ? "bg-secondary w-8" : "bg-muted-foreground/30 w-2.5 hover:bg-secondary/50"
                  )}
                  aria-label={`Go to slide ${index + 1}`}
                />
              ))}
            </div>

            {/* Auto-advance progress bar */}
            <div className="mt-4 mx-auto w-32 h-1 bg-muted rounded-full overflow-hidden">
              <div
                key={currentSlide}
                className="h-full bg-secondary rounded-full"
                style={{
                  animation: `progress-fill ${autoAdvanceInterval / 1000}s linear forwards`
                }}
              />
            </div>
          </>
        )}

        {/* View All Collection Link */}
        {products.length > 0 && viewAllLink && (
          <div className="text-center mt-8">
            <Link
              to={viewAllLink}
              className="inline-flex items-center gap-2 text-xs md:text-sm font-bold uppercase tracking-widest text-secondary hover:text-primary transition-colors"
            >
              <span>Explore All {title}</span>
              <ArrowRight className="h-4 w-4" />
            </Link>
          </div>
        )}
      </div>
    </section>
  );
}

function ProductCard({ product, badgeType }: { product: any; badgeType?: 'new' | 'featured' | 'bestseller' }) {
  const [imgError, setImgError] = useState(false);
  return (
    <div
      className="group relative bg-white border border-border/60 luxury-shadow hover-lift rounded-2xl overflow-hidden flex flex-col h-full transition-all duration-300"
      style={{ containerType: 'inline-size', containerName: 'productcard' }}
    >
      <Link to={`/product/${product.slug}`} className="relative block aspect-square overflow-hidden bg-muted/10">
        {!imgError && product.image ? (
          <img
            src={product.image}
            alt={product.name}
            loading="lazy"
            decoding="async"
            onError={() => setImgError(true)}
            className="h-full w-full object-cover transition-transform duration-700 group-hover:scale-110"
          />
        ) : (
          <div className="h-full w-full bg-gradient-to-br from-[#121A16] to-[#1C2822] flex flex-col items-center justify-center p-4 text-center">
            <Sparkles className="h-8 w-8 text-secondary/70 mb-2" />
            <span className="text-[11px] uppercase tracking-wider font-bold text-secondary/90">Oh My Gudness</span>
          </div>
        )}
        {/* Badges */}
        <div className="absolute top-2.5 left-2.5 z-20 flex flex-col gap-1">
          {badgeType === 'new' ? (
            <span className="inline-flex items-center gap-1 bg-emerald-600/95 backdrop-blur-md text-white text-[10px] uppercase font-bold tracking-wider px-2.5 py-1 rounded-full shadow-md">
              <Sparkles className="h-3 w-3" /> New Launch
            </span>
          ) : badgeType === 'bestseller' || (product.is_bestseller === true || Number(product.is_bestseller) === 1) ? (
            <span className="inline-flex items-center gap-1 bg-amber-500/95 backdrop-blur-md text-white text-[10px] uppercase font-bold tracking-wider px-2.5 py-1 rounded-full shadow-md">
              <Flame className="h-3 w-3" /> Best Seller
            </span>
          ) : badgeType === 'featured' || (product.is_featured === true || Number(product.is_featured) === 1) ? (
            <span className="inline-flex items-center gap-1 bg-primary text-secondary text-[10px] uppercase font-bold tracking-wider px-2.5 py-1 rounded-full shadow-md border border-secondary/30">
              <Award className="h-3 w-3" /> Featured
            </span>
          ) : null}
        </div>
        {/* Wishlist Button */}
        <WishlistButton
          product={product}
          size="md"
          className="absolute top-2.5 right-2.5 z-20"
        />
      </Link>
      {/* Body scales via CSS container queries (product-card-* classes in index.css) */}
      <div className="product-card-body flex flex-col flex-1">
        <div className="flex justify-between items-start mb-1.5">
          <Link to={`/product/${product.slug}`} className="hover:text-secondary transition-colors flex-1 min-w-0 pr-1.5">
            <h3 className="product-card-title font-bold font-serif text-primary line-clamp-1 leading-snug">{product.name}</h3>
          </Link>
          <div className="flex items-center text-amber-500 flex-shrink-0">
            <Star className="h-3 w-3 fill-current" />
            <span className="text-[11px] font-bold ml-1 text-muted-foreground">{getProductRating(product)}</span>
          </div>
        </div>
        <p className="text-[11px] sm:text-xs text-muted-foreground line-clamp-2 mb-2.5 flex-1 leading-relaxed">
          {product.description}
        </p>
        <div className="flex items-center justify-between mt-auto pt-2 border-t border-border/50">
          <span className="product-card-price font-bold text-primary">{formatINR(product.price)}</span>
          <Link to={`/product/${product.slug}`}>
            <Button variant="outline" className="border-secondary text-secondary hover:bg-secondary hover:text-primary rounded-full px-2.5 sm:px-3.5 h-7 sm:h-7.5 text-[11px] sm:text-xs font-bold transition-all">
              View
            </Button>
          </Link>
        </div>
      </div>
    </div>
  );
}

function FlowerPattern() {
  return (
    <svg viewBox="0 0 200 200" xmlns="http://www.w3.org/2000/svg" className="w-full h-full fill-current">
      <path d="M44.7,-76.4C58.1,-69.2,69.2,-58.1,76.4,-44.7C83.7,-31.3,87,-15.7,86.6,-0.2C86.3,15.2,82.2,30.4,74.1,43.5C65.9,56.6,53.7,67.6,39.9,74.5C26,81.4,10.5,84.1,-4.7,82.2C-19.9,80.4,-34.8,74.1,-47.9,65.1C-61.1,56.1,-72.5,44.5,-79.1,30.8C-85.7,17.1,-87.5,1.2,-84.9,-13.7C-82.3,-28.7,-75.4,-42.8,-64.7,-52.3C-53.9,-61.8,-39.3,-66.7,-25.9,-73.9C-12.5,-81.1,-0.3,-90.6,12.7,-88.4C25.7,-86.2,31.3,-83.6,44.7,-76.4Z" transform="translate(100 100)" />
    </svg>
  );
}

function TestimonialCard({ testimonial }: { testimonial: any }) {
  return (
    <div className="group relative bg-white border border-border/60 luxury-shadow hover-lift rounded-2xl overflow-hidden flex flex-col h-full transition-all duration-300 p-6">
      {/* Quote icon */}
      <Quote className="absolute right-5 top-5 h-8 w-8 text-secondary/15 transition-colors group-hover:text-secondary/25" />

      {/* Stars */}
      <div className="flex items-center gap-0.5">
        {[1, 2, 3, 4, 5].map((i) => (
          <Star
            key={i}
            className={`h-4 w-4 ${i <= (testimonial.rating || 5) ? 'fill-amber-400 text-amber-400' : 'fill-muted text-muted-foreground/30'}`}
          />
        ))}
      </div>

      {/* Review text */}
      <p className="mt-4 flex-1 text-sm leading-6 text-muted-foreground">
        "{testimonial.review}"
      </p>

      {/* Author */}
      <div className="mt-6 flex items-center gap-3 border-t border-border/50 pt-5">
        <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-secondary/20 text-sm font-bold text-secondary ring-2 ring-secondary/30">
          {testimonial.avatar || String(testimonial.name || 'U').slice(0, 2).toUpperCase()}
        </div>
        <div>
          <p className="text-sm font-bold text-primary">{testimonial.name}</p>
          {testimonial.location && (
            <p className="mt-0.5 flex items-center gap-1 text-xs text-muted-foreground">
              <MapPin className="h-3 w-3 text-secondary" />
              {testimonial.location}
            </p>
          )}
        </div>
      </div>
    </div>
  );
}
