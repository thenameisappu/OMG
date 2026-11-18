import { Sparkles, Star, Quote, Heart } from 'lucide-react';
import { cn } from '@/lib/utils';

export interface TeamShowcaseProps {
  className?: string;
  autoPlay?: boolean;
}

export function TeamShowcase({ className }: TeamShowcaseProps) {
  return (
    <div className={cn('w-full max-w-5xl mx-auto', className)}>
      {/* ── Main Founder Editorial Persona Card ── */}
      <div className="relative rounded-3xl bg-[#FCF8F3] dark:bg-[#1A1816] border border-[#EADBCE] dark:border-secondary/20 p-6 sm:p-10 md:p-14 lg:p-16 shadow-xl overflow-hidden transition-all duration-500">
        {/* Subtle Decorative Background Watermark */}
        <Quote className="absolute -right-6 -bottom-6 w-48 h-48 sm:w-64 sm:h-64 text-[#EEDBCE]/40 dark:text-secondary/5 pointer-events-none rotate-12" />
        <div className="absolute top-0 right-0 w-96 h-96 bg-secondary/10 rounded-full blur-3xl pointer-events-none" />

        <div className="relative z-10 space-y-6 md:space-y-8">
          
          {/* Top Label */}
          <div className="inline-flex items-center gap-2 text-xs font-bold uppercase tracking-[0.25em] text-[#8C6D58] dark:text-secondary">
            <Sparkles className="w-3.5 h-3.5 text-secondary" />
            <span>Founder&apos;s Story &amp; Vision</span>
          </div>

          {/* Lead Opening Question in Italic Serif */}
          <blockquote className="font-serif italic text-2xl sm:text-3xl md:text-4xl lg:text-[38px] leading-snug text-[#8F5A42] dark:text-[#E2AB65] font-normal">
            &ldquo;What if every gift could tell a story and every surprise could create a memory?&rdquo;
          </blockquote>

          {/* Rich Editorial Story Paragraphs */}
          <div className="space-y-4 text-[#554339] dark:text-muted-foreground/90 text-sm sm:text-base md:text-lg leading-relaxed font-normal">
            <p>
              That thought inspired OhMyGudness. A little world of creativity, emotions and thoughtful surprises, created to make life&apos;s moments extra special.
            </p>
            <p>
              A passion for creativity. A love for surprises. A belief in meaningful gestures is the heart of OhMyGudness.
            </p>
            <p className="font-medium text-[#44332B] dark:text-foreground">
              We exist to turn thoughtful ideas into beautiful experiences and everyday moments into extraordinary memories.
            </p>
          </div>

          {/* Core Values Chips */}
          <div className="flex flex-wrap gap-2.5 pt-1">
            <div className="flex items-center gap-1.5 text-xs px-3.5 py-1.5 rounded-xl bg-white/80 dark:bg-card/80 border border-[#E0CFBF] dark:border-border text-[#634E42] dark:text-foreground font-semibold shadow-2xs">
              <Sparkles className="w-3 h-3 text-secondary" />
              <span>Passion for Creativity</span>
            </div>
            <div className="flex items-center gap-1.5 text-xs px-3.5 py-1.5 rounded-xl bg-white/80 dark:bg-card/80 border border-[#E0CFBF] dark:border-border text-[#634E42] dark:text-foreground font-semibold shadow-2xs">
              <Heart className="w-3 h-3 text-secondary fill-secondary/20" />
              <span>Love for Surprises</span>
            </div>
            <div className="flex items-center gap-1.5 text-xs px-3.5 py-1.5 rounded-xl bg-white/80 dark:bg-card/80 border border-[#E0CFBF] dark:border-border text-[#634E42] dark:text-foreground font-semibold shadow-2xs">
              <Star className="w-3 h-3 text-secondary fill-secondary/20" />
              <span>Meaningful Gestures</span>
            </div>
          </div>

          {/* Person Bio, Name & Title Signature Footer */}
          <div className="pt-6 sm:pt-8 border-t border-[#EADBCE] dark:border-secondary/20 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div className="flex items-center gap-4">
              {/* Luxury Monogram Crest */}
              <div className="w-14 h-14 sm:w-16 sm:h-16 rounded-2xl bg-gradient-to-br from-[#E8D5C8] via-[#FCF8F3] to-[#EADBCE] dark:from-[#2A231F] dark:to-[#1A1816] border-2 border-secondary/40 shadow-md flex items-center justify-center shrink-0">
                <span className="font-serif font-bold text-xl sm:text-2xl text-primary dark:text-secondary">AS</span>
              </div>
              <div>
                <h4 className="font-serif text-2xl sm:text-3xl font-bold text-primary tracking-tight">
                  Aiswarya Setty
                </h4>
                <p className="text-[#8C6D58] dark:text-secondary text-xs sm:text-sm font-bold uppercase tracking-widest mt-0.5">
                  Founder
                </p>
              </div>
            </div>

            <div className="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-white/60 dark:bg-card/60 border border-[#E0CFBF]/80 dark:border-secondary/20 text-[#8C6D58] dark:text-secondary text-xs font-semibold self-start sm:self-center">
              <span>OhMyGudness • Handcrafted in Bangalore</span>
            </div>
          </div>

        </div>
      </div>
    </div>
  );
}
