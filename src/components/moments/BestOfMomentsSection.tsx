import { useState, useEffect, useRef, useMemo, useCallback } from 'react';
import { Link } from 'react-router-dom';
import { ArrowRight, ChevronLeft, ChevronRight, RefreshCw, Sparkles } from 'lucide-react';
import { cn } from '@/lib/utils';
import { surpriseService } from '@/services/api';
import { useOnNetworkRestored } from '@/contexts/NetworkContext';
import {
  BESPOKE_EXPERIENCES_CACHE_KEY,
  MomentExperienceCard,
  MomentExperienceItem,
  MomentExperienceModal,
  getInitialCachedExperiences,
  isActiveExperience,
  mapExperienceToMomentItem,
} from '@/components/moments/MomentExperienceCard';

export function BestOfMomentsSection() {
  const initialCached = useMemo(() => getInitialCachedExperiences(), []);
  const [experiences, setExperiences] = useState<any[]>(initialCached);
  const [loading, setLoading] = useState(initialCached.length === 0);
  const [fetchError, setFetchError] = useState(false);
  const [activeExperienceModal, setActiveExperienceModal] = useState<MomentExperienceItem | null>(null);
  const [currentSlide, setCurrentSlide] = useState(0);

  const touchStartXRef = useRef<number | null>(null);
  const touchEndXRef = useRef<number | null>(null);

  const loadExperiences = useCallback(async () => {
    try {
      if (experiences.length === 0) {
        setLoading(true);
      }
      setFetchError(false);
      const res = await surpriseService.getData();
      if (res && res.success && Array.isArray(res.experiences)) {
        const activeOnly = res.experiences.filter(isActiveExperience);
        setExperiences(activeOnly);
        if (activeOnly.length > 0) {
          try {
            localStorage.setItem(BESPOKE_EXPERIENCES_CACHE_KEY, JSON.stringify(activeOnly));
          } catch {
            // Ignore localStorage quota/privacy errors
          }
        }
      }
    } catch (err) {
      console.error('Failed to load Best of Moments experiences:', err);
      if (experiences.length === 0) {
        setFetchError(true);
      }
    } finally {
      setLoading(false);
    }
  }, [experiences.length]);

  useEffect(() => {
    loadExperiences();
  }, [loadExperiences]);

  useOnNetworkRestored(() => {
    loadExperiences();
  });

  const momentItems = useMemo(
    () => experiences.map((exp, idx) => mapExperienceToMomentItem(exp, idx)),
    [experiences]
  );

  // Match Moments page landscape grid density: 3 on desktop (lg), 2 on tablet (md), 1 on mobile
  const getResponsiveVisibleCount = () => {
    if (typeof window === 'undefined') return 3;
    const w = window.innerWidth;
    if (w >= 1024) return 3;
    if (w >= 768) return 2;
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

  const maxSlide = Math.max(0, momentItems.length - visibleCount);

  useEffect(() => {
    if (currentSlide > maxSlide) {
      setCurrentSlide(maxSlide);
    }
  }, [maxSlide, currentSlide]);

  const autoAdvanceInterval = 10000;

  useEffect(() => {
    if (momentItems.length <= visibleCount || activeExperienceModal) return;
    const timer = setInterval(() => {
      setCurrentSlide((prev) => (prev >= maxSlide ? 0 : prev + 1));
    }, autoAdvanceInterval);
    return () => clearInterval(timer);
  }, [momentItems.length, maxSlide, visibleCount, activeExperienceModal]);

  const nextSlide = () => {
    setCurrentSlide((prev) => (prev >= maxSlide ? 0 : prev + 1));
  };

  const prevSlide = () => {
    setCurrentSlide((prev) => (prev <= 0 ? maxSlide : prev - 1));
  };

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

  return (
    <section
      id="best-of-moments"
      className="py-10 sm:py-16 md:py-24 border-y border-border/60 bg-[#FAF6F0]/60 dark:bg-muted/10 transition-colors"
    >
      <div className="container text-center mb-10 md:mb-16 space-y-4">
        <div className="inline-flex items-center justify-center gap-1.5 text-secondary font-bold text-xs uppercase tracking-widest">
          <Sparkles className="h-3.5 w-3.5 text-secondary" />
          <span>Oh My Moment's &bull; Curated Experiences</span>
        </div>
        <h2 className="text-2xl sm:text-4xl lg:text-5xl font-bold tracking-tight text-primary font-serif">
          Best of Moments
        </h2>
        <div className="h-1 w-24 bg-secondary mx-auto rounded-full" />
        <p className="text-base md:text-lg text-muted-foreground max-w-2xl mx-auto leading-relaxed">
          Explore our signature Oh My Moment's experiences — secret proposals, midnight doorstep reveals, candlelit dinners, and bespoke celebration styling.
        </p>
      </div>

      <div className="container relative">
        <div
          className="overflow-hidden"
          onTouchStart={handleTouchStart}
          onTouchMove={handleTouchMove}
          onTouchEnd={handleTouchEnd}
        >
          {loading && momentItems.length === 0 ? (
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 md:gap-8">
              {[0, 1, 2].map((i) => (
                <div
                  key={i}
                  className="rounded-3xl border border-border/80 bg-white dark:bg-card p-5 space-y-4 animate-pulse"
                >
                  <div className="aspect-[16/10] bg-muted/60 rounded-2xl w-full" />
                  <div className="h-5 bg-muted/60 rounded-md w-3/4" />
                  <div className="h-4 bg-muted/40 rounded-md w-full" />
                  <div className="h-4 bg-muted/30 rounded-md w-1/2" />
                </div>
              ))}
            </div>
          ) : momentItems.length === 0 ? (
            <div className="text-center py-12 max-w-md mx-auto">
              <p className="text-muted-foreground italic text-base mb-4">
                {fetchError
                  ? 'Unable to load bespoke experiences right now. Please tap retry.'
                  : 'No bespoke moments available at this time.'}
              </p>
              {fetchError && (
                <button
                  type="button"
                  onClick={() => loadExperiences()}
                  className="inline-flex items-center gap-2 px-5 py-2 rounded-full bg-secondary text-primary font-bold text-xs shadow-sm hover:opacity-90 transition-all"
                >
                  <RefreshCw className="w-3.5 h-3.5" /> Retry
                </button>
              )}
            </div>
          ) : (
            <div
              className="flex -mx-3 md:-mx-4 transition-transform duration-700 ease-in-out"
              style={{
                transform: `translateX(calc(-${currentSlide} * (100% / ${visibleCount})))`,
              }}
            >
              {momentItems.map((service) => (
                <div
                  key={service.id}
                  style={{ width: `${100 / visibleCount}%`, flexShrink: 0 }}
                  className="px-3 md:px-4"
                >
                  <MomentExperienceCard
                    service={service}
                    onSelect={(item) => setActiveExperienceModal(item)}
                  />
                </div>
              ))}
            </div>
          )}
        </div>

        {/* Navigation Arrows */}
        {momentItems.length > visibleCount && (
          <>
            <button
              onClick={prevSlide}
              className="absolute left-1 sm:-left-3 md:-left-5 top-1/2 -translate-y-1/2 bg-white/95 hover:bg-secondary hover:text-primary p-2 md:p-3 rounded-full shadow-lg transition-all hover:scale-110 z-20 border border-border"
              aria-label="Previous Best of Moments slide"
            >
              <ChevronLeft className="h-4 w-4 md:h-5 md:w-5 text-primary" />
            </button>
            <button
              onClick={nextSlide}
              className="absolute right-1 sm:-right-3 md:-right-5 top-1/2 -translate-y-1/2 bg-white/95 hover:bg-secondary hover:text-primary p-2 md:p-3 rounded-full shadow-lg transition-all hover:scale-110 z-20 border border-border"
              aria-label="Next Best of Moments slide"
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
                    'h-2.5 rounded-full transition-all duration-300',
                    currentSlide === index
                      ? 'bg-secondary w-8'
                      : 'bg-muted-foreground/30 w-2.5 hover:bg-secondary/50'
                  )}
                  aria-label={`Go to Best of Moments slide ${index + 1}`}
                />
              ))}
            </div>

            {/* Auto-advance progress bar */}
            <div className="mt-4 mx-auto w-32 h-1 bg-muted rounded-full overflow-hidden">
              <div
                key={currentSlide}
                className="h-full bg-secondary rounded-full"
                style={{
                  animation: `progress-fill ${autoAdvanceInterval / 1000}s linear forwards`,
                }}
              />
            </div>
          </>
        )}

        {/* View All Moments Link */}
        {momentItems.length > 0 && (
          <div className="text-center mt-8">
            <Link
              to="/products?category=occasions"
              className="inline-flex items-center gap-2 text-xs md:text-sm font-bold uppercase tracking-widest text-secondary hover:text-primary transition-colors"
            >
              <span>Explore All Oh My Moment's</span>
              <ArrowRight className="h-4 w-4" />
            </Link>
          </div>
        )}
      </div>

      <MomentExperienceModal
        experience={activeExperienceModal}
        onClose={() => setActiveExperienceModal(null)}
      />
    </section>
  );
}
