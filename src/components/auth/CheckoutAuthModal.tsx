import { useState, useEffect } from 'react';
import { useNavigate } from 'react-router-dom';
import { ArrowLeft, ArrowRight, KeyRound, Loader2, LogIn, Mail, ShieldCheck, Sparkles, UserCheck, X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAuth } from '@/contexts/AuthContext';
import { useToast } from '@/hooks/use-toast';

interface CheckoutAuthModalProps {
  open: boolean;
  onClose: () => void;
  onVerified: () => void;
  redirectAfterLogin?: string;
}

type ModalStep = 'choice' | 'guest-email' | 'guest-otp';

export function CheckoutAuthModal({
  open,
  onClose,
  onVerified,
  redirectAfterLogin = '/checkout',
}: CheckoutAuthModalProps) {
  const navigate = useNavigate();
  const { toast } = useToast();
  const { guestSendOtp, guestVerifyOtp } = useAuth();

  const [step, setStep] = useState<ModalStep>('choice');
  const [email, setEmail] = useState('');
  const [otp, setOtp] = useState('');
  const [website, setWebsite] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [cooldown, setCooldown] = useState(0);

  useEffect(() => {
    if (!open) {
      setStep('choice');
      setOtp('');
      setSubmitting(false);
    }
  }, [open]);

  useEffect(() => {
    if (cooldown <= 0) return;
    const timer = setInterval(() => {
      setCooldown((prev) => (prev > 0 ? prev - 1 : 0));
    }, 1000);
    return () => clearInterval(timer);
  }, [cooldown]);

  if (!open) return null;

  const handleGoToLogin = () => {
    onClose();
    navigate('/login', { state: { from: { pathname: redirectAfterLogin } } });
  };

  const handleSendGuestOtp = async (e: React.FormEvent) => {
    e.preventDefault();
    const trimmed = email.trim();
    if (!trimmed || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(trimmed)) {
      toast({
        title: 'Valid Email Required',
        description: 'Please enter a valid email address to receive your one-time OTP.',
        variant: 'destructive',
      });
      return;
    }

    setSubmitting(true);
    try {
      const res = await guestSendOtp(trimmed, website);
      if (res?.dev_otp) setOtp(String(res.dev_otp));
      setStep('guest-otp');
      setCooldown(60);
    } catch {
      // Toast already handled in AuthContext
    } finally {
      setSubmitting(false);
    }
  };

  const handleResendGuestOtp = async () => {
    if (cooldown > 0 || submitting) return;
    setSubmitting(true);
    try {
      const res = await guestSendOtp(email.trim(), website);
      if (res?.dev_otp) setOtp(String(res.dev_otp));
      setCooldown(60);
    } catch {
      // Toast handled in AuthContext
    } finally {
      setSubmitting(false);
    }
  };

  const handleVerifyGuestOtp = async (e: React.FormEvent) => {
    e.preventDefault();
    if (otp.length !== 6) {
      toast({
        title: 'Invalid OTP',
        description: 'Please enter the 6-digit verification code sent to your email.',
        variant: 'destructive',
      });
      return;
    }

    setSubmitting(true);
    try {
      await guestVerifyOtp(email.trim(), otp);
      onVerified();
    } catch {
      // Toast handled in AuthContext
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-sm animate-fade-in"
      onClick={(e) => {
        if (e.target === e.currentTarget && !submitting) onClose();
      }}
    >
      <div className="bg-white w-full max-w-md rounded-3xl overflow-hidden shadow-2xl border border-secondary/30 animate-scale-in">
        {/* Luxury Header */}
        <div className="bg-primary text-white p-6 relative border-b border-secondary/20">
          <button
            type="button"
            onClick={onClose}
            disabled={submitting}
            className="absolute top-4 right-4 h-8 w-8 rounded-full bg-white/10 hover:bg-white/20 flex items-center justify-center text-white transition-colors"
            aria-label="Close popup"
          >
            <X className="h-4 w-4" />
          </button>

          <div className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-secondary/20 border border-secondary/40 text-secondary text-[10px] font-bold uppercase tracking-widest mb-2.5">
            <Sparkles className="h-3 w-3" /> Express Checkout
          </div>
          <h3 className="text-2xl font-serif font-bold text-white leading-tight">
            {step === 'choice' && 'How Would You Like to Checkout?'}
            {step === 'guest-email' && 'Guest Checkout via Email OTP'}
            {step === 'guest-otp' && 'Verify Your Email Code'}
          </h3>
          <p className="text-xs text-white/75 mt-1">
            {step === 'choice' && 'Sign in to your account or verify your email with a quick one-time OTP — no sign up needed.'}
            {step === 'guest-email' && 'Enter your email address to receive a one-time 6-digit verification code.'}
            {step === 'guest-otp' && `Enter the 6-digit code sent to ${email.trim()}`}
          </p>
        </div>

        {/* Body */}
        <div className="p-6 space-y-5">
          {step === 'choice' && (
            <div className="space-y-3.5">
              {/* Guest OTP Option */}
              <button
                type="button"
                onClick={() => setStep('guest-email')}
                className="w-full text-left p-4 rounded-2xl border-2 border-secondary bg-secondary/5 hover:bg-secondary/10 transition-all group flex items-start gap-3.5 shadow-sm"
              >
                <div className="h-10 w-10 rounded-xl bg-secondary text-primary flex items-center justify-center shrink-0 mt-0.5 shadow-sm">
                  <KeyRound className="h-5 w-5" />
                </div>
                <div className="flex-1 min-w-0">
                  <div className="flex items-center justify-between gap-2">
                    <span className="font-bold text-primary text-sm">Checkout as Guest (One-Time OTP)</span>
                    <ArrowRight className="h-4 w-4 text-secondary group-hover:translate-x-1 transition-transform shrink-0" />
                  </div>
                  <p className="text-xs text-muted-foreground mt-1 leading-relaxed">
                    No password or full sign-up required. Verify your email once, continue shopping, and pay directly at checkout.
                  </p>
                </div>
              </button>

              <div className="relative flex py-1 items-center">
                <div className="flex-grow border-t border-border" />
                <span className="flex-shrink mx-3 text-[10px] font-bold uppercase tracking-widest text-muted-foreground">or</span>
                <div className="flex-grow border-t border-border" />
              </div>

              {/* Login / Sign Up Option */}
              <button
                type="button"
                onClick={handleGoToLogin}
                className="w-full text-left p-4 rounded-2xl border border-border hover:border-primary/40 hover:bg-muted/30 transition-all group flex items-start gap-3.5"
              >
                <div className="h-10 w-10 rounded-xl bg-primary text-white flex items-center justify-center shrink-0 mt-0.5">
                  <LogIn className="h-5 w-5 text-secondary" />
                </div>
                <div className="flex-1 min-w-0">
                  <div className="flex items-center justify-between gap-2">
                    <span className="font-bold text-primary text-sm">Login / Sign Up</span>
                    <ArrowRight className="h-4 w-4 text-muted-foreground group-hover:text-primary group-hover:translate-x-1 transition-all shrink-0" />
                  </div>
                  <p className="text-xs text-muted-foreground mt-1 leading-relaxed">
                    Sign in to access saved delivery addresses, wishlist, and full order tracking.
                  </p>
                </div>
              </button>

              <div className="flex items-center justify-center gap-1.5 text-[11px] text-muted-foreground pt-1">
                <ShieldCheck className="h-3.5 w-3.5 text-emerald-600" />
                <span>256-Bit Encrypted &bull; Verified Email Order Updates</span>
              </div>
            </div>
          )}

          {step === 'guest-email' && (
            <form onSubmit={handleSendGuestOtp} className="space-y-4">
              {/* Invisible bot honeypot */}
              <div className="hidden" aria-hidden="true" style={{ display: 'none' }}>
                <input
                  type="text"
                  name="website"
                  tabIndex={-1}
                  autoComplete="off"
                  value={website}
                  onChange={(e) => setWebsite(e.target.value)}
                />
              </div>

              <div className="space-y-1.5">
                <Label htmlFor="guest-checkout-email" className="text-xs font-bold uppercase tracking-wider text-primary">
                  Your Email Address
                </Label>
                <div className="relative">
                  <Mail className="absolute left-3.5 top-3.5 h-4 w-4 text-muted-foreground" />
                  <Input
                    id="guest-checkout-email"
                    type="email"
                    placeholder="you@example.com"
                    value={email}
                    onChange={(e) => setEmail(e.target.value)}
                    required
                    autoFocus
                    disabled={submitting}
                    className="h-12 pl-10 rounded-xl border-border focus:border-secondary text-sm"
                  />
                </div>
                <p className="text-[11px] text-muted-foreground">
                  We'll pre-fill this email at checkout and send your order confirmation here.
                </p>
              </div>

              <Button
                type="submit"
                variant="secondary"
                disabled={submitting}
                className="w-full h-12 rounded-full font-bold text-sm shadow-lg gold-glow"
              >
                {submitting ? (
                  <>
                    <Loader2 className="mr-2 h-4 w-4 animate-spin" /> Sending OTP...
                  </>
                ) : (
                  <>
                    Send One-Time OTP <ArrowRight className="ml-2 h-4 w-4" />
                  </>
                )}
              </Button>

              <div className="flex items-center justify-between text-xs pt-1">
                <button
                  type="button"
                  onClick={() => setStep('choice')}
                  className="inline-flex items-center text-muted-foreground hover:text-primary font-medium"
                >
                  <ArrowLeft className="mr-1 h-3.5 w-3.5" /> Back
                </button>
                <button
                  type="button"
                  onClick={handleGoToLogin}
                  className="text-secondary font-bold hover:underline"
                >
                  Use Password Login / Sign Up
                </button>
              </div>
            </form>
          )}

          {step === 'guest-otp' && (
            <form onSubmit={handleVerifyGuestOtp} className="space-y-4">
              <div className="space-y-1.5">
                <Label htmlFor="guest-checkout-otp" className="text-xs font-bold uppercase tracking-wider text-primary text-center block">
                  Enter 6-Digit OTP
                </Label>
                <Input
                  id="guest-checkout-otp"
                  type="text"
                  inputMode="numeric"
                  maxLength={6}
                  placeholder="123456"
                  value={otp}
                  onChange={(e) => setOtp(e.target.value.replace(/\D/g, '').slice(0, 6))}
                  required
                  autoFocus
                  disabled={submitting}
                  className="h-14 text-center text-2xl font-mono tracking-[0.5em] rounded-xl border-border focus:border-secondary shadow-inner"
                />
                <p className="text-[11px] text-muted-foreground text-center pt-1">
                  ⏱️ Valid for 10 minutes. Check your inbox or spam folder.
                </p>
              </div>

              <Button
                type="submit"
                variant="secondary"
                disabled={submitting || otp.length !== 6}
                className="w-full h-12 rounded-full font-bold text-sm shadow-lg gold-glow"
              >
                {submitting ? (
                  <>
                    <Loader2 className="mr-2 h-4 w-4 animate-spin" /> Verifying...
                  </>
                ) : (
                  <>
                    <UserCheck className="mr-2 h-4 w-4" /> Verify &amp; Continue to Checkout
                  </>
                )}
              </Button>

              <div className="flex items-center justify-between text-xs pt-1">
                <button
                  type="button"
                  onClick={() => setStep('guest-email')}
                  disabled={submitting}
                  className="inline-flex items-center text-muted-foreground hover:text-primary font-medium"
                >
                  <ArrowLeft className="mr-1 h-3.5 w-3.5" /> Change Email
                </button>
                <button
                  type="button"
                  onClick={handleResendGuestOtp}
                  disabled={submitting || cooldown > 0}
                  className="text-secondary font-bold hover:underline disabled:opacity-50"
                >
                  {cooldown > 0 ? `Resend in ${cooldown}s` : 'Resend OTP'}
                </button>
              </div>
            </form>
          )}
        </div>
      </div>
    </div>
  );
}
