import { lazy, type ReactNode } from 'react';
import Home from './pages/Home';

const Products = lazy(() => import('./pages/Products'));
const ProductDetail = lazy(() => import('./pages/ProductDetail'));
const Cart = lazy(() => import('./pages/Cart'));
const Checkout = lazy(() => import('./pages/Checkout'));
const SurpriseServices = lazy(() => import('./pages/SurpriseServices'));
const Subscriptions = lazy(() => import('./pages/Subscriptions'));
const Wishlist = lazy(() => import('./pages/Wishlist'));
const Login = lazy(() => import('./pages/Login'));
const VerifyOtp = lazy(() => import('./pages/VerifyOtp'));
const ForgotPassword = lazy(() => import('./pages/ForgotPassword'));
const DeliveryInfo = lazy(() => import('./pages/DeliveryInfo'));
const FAQ = lazy(() => import('./pages/FAQ'));
const TermsAndConditions = lazy(() => import('./pages/TermsAndConditions'));
const About = lazy(() => import('./pages/About'));
const NotFound = lazy(() => import('./pages/NotFound'));
const Orders = lazy(() => import('./pages/Orders'));
const Profile = lazy(() => import('./pages/Profile'));

interface RouteConfig {
  name: string;
  path: string;
  element: ReactNode;
}

const routes: RouteConfig[] = [
  {
    name: 'Home',
    path: '/',
    element: <Home />
  },
  {
    name: 'Products',
    path: '/products',
    element: <Products />
  },
  {
    name: 'Product Detail',
    path: '/product/:slug',
    element: <ProductDetail />
  },
  {
    name: 'Cart',
    path: '/cart',
    element: <Cart />
  },
  {
    name: 'Checkout',
    path: '/checkout',
    element: <Checkout />
  },
  {
    name: 'Surprise Services',
    path: '/surprise-services',
    element: <SurpriseServices />
  },
  {
    name: 'Subscriptions',
    path: '/subscriptions',
    element: <Subscriptions />
  },
  {
    name: 'Wishlist',
    path: '/wishlist',
    element: <Wishlist />
  },
  {
    name: 'Login',
    path: '/login',
    element: <Login />
  },
  {
    name: 'Sign Up',
    path: '/signup',
    element: <Login />
  },
  {
    name: 'Verify Email',
    path: '/verify-otp',
    element: <VerifyOtp />
  },
  {
    name: 'Forgot Password',
    path: '/forgot-password',
    element: <ForgotPassword />
  },
  {
    name: 'Delivery Info',
    path: '/delivery-info',
    element: <DeliveryInfo />
  },
  {
    name: 'About',
    path: '/about',
    element: <About />
  },
  {
    name: 'FAQ',
    path: '/faq',
    element: <FAQ />
  },
  {
    name: 'Terms & Conditions',
    path: '/terms',
    element: <TermsAndConditions />
  },
  {
    name: 'My Orders',
    path: '/orders',
    element: <Orders />
  },
  {
    name: 'My Profile',
    path: '/profile',
    element: <Profile />
  },
  {
    name: 'Not Found',
    path: '*',
    element: <NotFound />
  }
];

export default routes;
