import React from 'react';
import { Link } from 'react-router-dom';
import { ArrowRight, Check, Eye, Sparkles, X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import ExperienceImageCarousel from '@/components/common/ExperienceImageCarousel';

export const BESPOKE_EXPERIENCES_CACHE_KEY = 'omg_bespoke_experiences_cache_v1';

export interface MomentExperienceItem {
  id: string | number;
  title: string;
  subtitle: string;
  tag: string;
  image: string;
  images: string[];
  desc: string;
  highlights: string[];
  itinerary: string;
  icon?: React.ComponentType<{ className?: string }>;
}

export function isActiveExperience(exp: any): boolean {
  return Boolean(
    exp &&
      (exp.is_active === undefined ||
        exp.is_active === 1 ||
        exp.is_active === '1' ||
        exp.is_active === true)
  );
}

export function getInitialCachedExperiences(): any[] {
  if (typeof window === 'undefined') return [];
  try {
    const raw = localStorage.getItem(BESPOKE_EXPERIENCES_CACHE_KEY);
    if (raw) {
      const parsed = JSON.parse(raw);
      if (Array.isArray(parsed) && parsed.length > 0) {
        return parsed.filter(isActiveExperience);
      }
    }
  } catch {
    // Ignore storage/parse errors
  }
  return [];
}

export function mapExperienceToMomentItem(exp: any, idx = 0): MomentExperienceItem {
  let highlights: string[] = [];
  if (Array.isArray(exp.features)) {
    highlights = exp.features;
  } else if (typeof exp.features === 'string' && exp.features.trim()) {
    try {
      const parsed = JSON.parse(exp.features);
      highlights = Array.isArray(parsed) ? parsed : [exp.features];
    } catch {
      highlights = exp.features.split(',').map((s: string) => s.trim()).filter(Boolean);
    }
  }

  let expImages: string[] = [];
  if (Array.isArray(exp.images) && exp.images.length > 0) {
    expImages = exp.images.filter(Boolean);
  } else if (typeof exp.images === 'string' && exp.images.trim()) {
    try {
      const parsed = JSON.parse(exp.images);
      if (Array.isArray(parsed)) expImages = parsed.filter(Boolean);
    } catch {
      // Ignore parse errors
    }
  }
  if (expImages.length === 0 && exp.image) {
    expImages = [exp.image];
  }

  const fallbackImg = exp.image || '/images/moments/moment_event.jpg';

  return {
    id: exp.id || `exp-${idx}`,
    title: exp.title,
    subtitle: exp.subtitle || 'Bespoke Experience & Occasion Styling',
    tag: exp.badge || 'SIGNATURE CRAFT',
    image: fallbackImg,
    images: expImages.length > 0 ? expImages : [fallbackImg],
    desc:
      exp.description ||
      'Custom crafted celebration experience orchestrated with fresh luxury blooms, decor, and on-site coordination.',
    highlights:
      highlights.length > 0
        ? highlights
        : ['Custom Floristry & Decor', 'Dedicated On-Site Coordination', 'Complimentary Styling Setup'],
    itinerary:
      '1. Private Specialist Consultation → 2. Custom Floral & Decor Production → 3. On-Site Secret Execution',
  };
}

interface MomentExperienceCardProps {
  service: MomentExperienceItem;
  onSelect: (service: MomentExperienceItem) => void;
}

export function MomentExperienceCard({ service, onSelect }: MomentExperienceCardProps) {
  const ServiceIcon = service.icon || Sparkles;

  return (
    <div
      onClick={() => onSelect(service)}
      className="group relative bg-white dark:bg-card rounded-3xl overflow-hidden border border-border/80 luxury-shadow hover-lift cursor-pointer flex flex-col h-full transition-all duration-500 hover:border-secondary/60 hover:shadow-2xl"
    >
      {/* Landscape Photo Header with 10s Auto-rolling Carousel & Next/Prev Controls */}
      <ExperienceImageCarousel
        images={service.images || [service.image]}
        alt={service.title}
        className="relative aspect-[16/10] overflow-hidden bg-muted/20"
        imgClassName="transition-transform duration-700 group-hover:scale-105"
        intervalMs={10000}
      >
        <div className="absolute inset-0 bg-gradient-to-t from-black/85 via-black/35 to-transparent pointer-events-none" />

        {/* Tag badge */}
        <div className="absolute top-3.5 left-3.5 z-10 pointer-events-none">
          <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-black/60 backdrop-blur-md border border-white/20 text-white text-[10px] uppercase font-bold tracking-widest">
            <ServiceIcon className="h-3 w-3 text-secondary" />
            {service.tag}
          </span>
        </div>

        {/* Bespoke Tag */}
        <div className="absolute top-3.5 right-3.5 z-10 pointer-events-none">
          <span className="inline-flex items-center px-2.5 py-1 rounded-full bg-black/60 backdrop-blur-md border border-secondary/40 text-secondary text-[10px] uppercase font-bold tracking-wider">
            Bespoke Experience
          </span>
        </div>

        {/* Title inside photo overlay */}
        <div className="absolute bottom-3 left-4 right-4 text-white pointer-events-none z-10">
          <h3 className="text-xl font-bold font-serif leading-snug group-hover:text-secondary transition-colors">
            {service.title}
          </h3>
          <p className="text-xs text-white/80 line-clamp-1 mt-0.5 font-light">
            {service.subtitle}
          </p>
        </div>
      </ExperienceImageCarousel>

      {/* Body Details */}
      <div className="p-6 flex flex-col flex-1 justify-between gap-4">
        <p className="text-xs text-muted-foreground leading-relaxed line-clamp-2">
          {service.desc}
        </p>

        {/* Inclusions pill tags */}
        <div className="space-y-1.5 pt-2 border-t border-border/60">
          <p className="text-[10px] uppercase font-bold tracking-wider text-muted-foreground">Signature Inclusions:</p>
          <div className="flex flex-wrap gap-1.5">
            {(service.highlights || []).slice(0, 2).map((h: string, i: number) => (
              <span
                key={i}
                className="text-[11px] font-medium bg-muted/50 text-foreground px-2.5 py-1 rounded-md border border-border/50"
              >
                ✦ {h}
              </span>
            ))}
          </div>
        </div>

        {/* Interactive "View Experience Details" Action */}
        <div className="pt-3 border-t border-border/50 flex items-center justify-between text-xs font-bold text-secondary group-hover:text-primary transition-colors">
          <span className="flex items-center gap-1.5">
            <Eye className="h-4 w-4" /> View Experience Details
          </span>
          <ArrowRight className="h-4 w-4 transform group-hover:translate-x-1.5 transition-transform" />
        </div>
      </div>
    </div>
  );
}

interface MomentExperienceModalProps {
  experience: MomentExperienceItem | null;
  onClose: () => void;
}

export function MomentExperienceModal({ experience, onClose }: MomentExperienceModalProps) {
  if (!experience) return null;

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/75 backdrop-blur-sm animate-fade-in"
      onClick={(e) => {
        if (e.target === e.currentTarget) onClose();
      }}
    >
      <div className="bg-white dark:bg-card w-full max-w-3xl rounded-3xl overflow-hidden luxury-shadow border border-border flex flex-col max-h-[90vh] animate-scale-in">
        {/* Modal Header & Photo with 10s Auto-rolling Carousel & Next/Prev Controls */}
        <ExperienceImageCarousel
          images={experience.images || [experience.image]}
          alt={experience.title}
          className="relative aspect-[16/8] sm:aspect-[16/7] overflow-hidden bg-black"
          intervalMs={10000}
        >
          <div className="absolute inset-0 bg-gradient-to-t from-black/90 via-black/40 to-transparent pointer-events-none" />

          {/* Close button */}
          <button
            onClick={onClose}
            className="absolute top-4 right-4 h-9 w-9 rounded-full bg-black/60 text-white hover:bg-black flex items-center justify-center transition-colors z-30 cursor-pointer"
            aria-label="Close modal"
          >
            <X className="h-5 w-5" />
          </button>

          <div className="absolute bottom-4 left-6 right-6 text-white pointer-events-none z-10">
            <div className="flex items-center gap-2 mb-1.5">
              <span className="text-[10px] font-bold uppercase tracking-widest bg-secondary text-primary px-2.5 py-0.5 rounded-full">
                {experience.tag}
              </span>
              <span className="text-xs font-semibold text-secondary/90">
                Bespoke Celebration
              </span>
            </div>
            <h3 className="text-2xl sm:text-3xl font-bold font-serif leading-tight">
              {experience.title}
            </h3>
          </div>
        </ExperienceImageCarousel>

        {/* Modal Body */}
        <div className="p-6 sm:p-8 space-y-6 overflow-y-auto">
          <div>
            <h4 className="text-xs font-bold uppercase tracking-widest text-secondary mb-2">Experience Overview</h4>
            <p className="text-sm text-muted-foreground leading-relaxed">
              {experience.desc}
            </p>
          </div>

          {/* Highlights Grid */}
          <div>
            <h4 className="text-xs font-bold uppercase tracking-widest text-secondary mb-3">What's Included</h4>
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
              {experience.highlights.map((item: string, idx: number) => (
                <div key={idx} className="flex items-start gap-2.5 p-3 rounded-xl bg-muted/40 border border-border/50 text-xs font-medium">
                  <Check className="h-4 w-4 text-emerald-600 shrink-0 mt-0.5" />
                  <span>{item}</span>
                </div>
              ))}
            </div>
          </div>

          {/* Itinerary */}
          <div>
            <h4 className="text-xs font-bold uppercase tracking-widest text-secondary mb-2">Execution Itinerary</h4>
            <p className="text-xs font-medium text-foreground/90 bg-[#FAF6F0] dark:bg-muted/20 p-3.5 rounded-xl border border-secondary/20">
              {experience.itinerary}
            </p>
          </div>
        </div>

        {/* Modal Footer Actions */}
        <div className="p-6 border-t border-border/60 bg-muted/20 flex flex-col sm:flex-row gap-3 items-center justify-between">
          <div>
            <span className="text-xs text-muted-foreground">Experience Curation:</span>
            <p className="text-sm sm:text-base font-bold text-primary font-serif">Bespoke Proposal &bull; Custom Quote</p>
          </div>
          <div className="flex gap-2.5 w-full sm:w-auto">
            <Button
              variant="outline"
              onClick={onClose}
              className="flex-1 sm:flex-initial rounded-full h-11 px-6 text-xs font-bold"
            >
              Close
            </Button>
            <Link
              to={`/surprise-services?eventType=${encodeURIComponent(experience.title)}`}
              className="flex-1 sm:flex-initial"
            >
              <Button
                variant="secondary"
                className="w-full rounded-full h-11 px-8 text-xs font-bold shadow-md gold-glow"
              >
                <Sparkles className="mr-1.5 h-4 w-4" />
                Customize &amp; Book Experience
              </Button>
            </Link>
          </div>
        </div>
      </div>
    </div>
  );
}
