import { lazy, Suspense } from 'react';
import { BrowserRouter, Navigate, Route, Routes, useLocation } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { ApiError } from './lib/api';
import { AuthProvider } from './lib/auth';
import { BranchProvider } from './lib/branch';
import { CartProvider } from './lib/cart';
import { I18nProvider } from './lib/i18n';
import { ThemeProvider } from './lib/theme';
import { BrandProvider } from './lib/brand';
import { ToastProvider } from './lib/toast';
import { WishlistProvider } from './lib/wishlist';
import { LiveOrders } from './lib/realtime';
import { WebPush } from './lib/webpush';
import { AuthModalProvider, captureReferral, useAuthModal } from './components/AuthModal';
import { Layout } from './components/Layout';
import { Spinner } from './components/ui';
import Home from './pages/Home';
import { NotFound, CmsPageView, Showrooms, SignInRoute } from './pages/Misc';

captureReferral();

const Shop = lazy(() => import('./pages/Shop'));
const Product = lazy(() => import('./pages/Product'));
const Cart = lazy(() => import('./pages/Cart'));
const Checkout = lazy(() => import('./pages/Checkout'));
const Order = lazy(() => import('./pages/Order'));
const Account = lazy(() => import('./pages/Account').then((m) => ({ default: m.AccountLayout })));
const acc = <K extends string>(k: K) => lazy(() => import('./pages/Account').then((m) => ({ default: (m as any)[k] })));
const Overview = acc('Overview'), Orders = acc('Orders'), Addresses = acc('Addresses'), Wishlist = acc('Wishlist'), Loyalty = acc('LoyaltyPage'), Notifications = acc('Notifications'), Support = acc('Support'), Profile = acc('Profile'), MyAuctions = acc('MyAuctions');
const WalletPage = lazy(() => import('./pages/Wallet').then((m) => ({ default: m.WalletPage })));
const InvitePage = lazy(() => import('./pages/Wallet').then((m) => ({ default: m.InvitePage })));
const AuctionList = lazy(() => import('./pages/Auctions').then((m) => ({ default: m.AuctionList })));
const AuctionPage = lazy(() => import('./pages/Auctions').then((m) => ({ default: m.AuctionPage })));
const LotPage = lazy(() => import('./pages/Auctions').then((m) => ({ default: m.LotPage })));
const RepeatOrders = lazy(() => import('./pages/AccountRepeat').then((m) => ({ default: m.RepeatOrders })));
const RunningLow = lazy(() => import('./pages/AccountRepeat').then((m) => ({ default: m.RunningLow })));
const DealsPage = lazy(() => import('./pages/Deals').then((m) => ({ default: m.DealsPage })));
const DealPage = lazy(() => import('./pages/Deals').then((m) => ({ default: m.DealPage })));
const KitsPage = lazy(() => import('./pages/Kit').then((m) => ({ default: m.KitsPage })));
const KitPage = lazy(() => import('./pages/Kit'));
const CompanyArea = lazy(() => import('./pages/Company').then((m) => ({ default: m.CompanyArea })));

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      staleTime: 30_000, refetchOnWindowFocus: false,
      retry: (n, e) => !(e instanceof ApiError && e.status >= 400 && e.status < 500) && n < 2,
    },
  },
});

function Wishes({ children }: { children: React.ReactNode }) {
  const modal = useAuthModal();
  return <WishlistProvider onNeedAuth={() => modal.open()}>{children}</WishlistProvider>;
}

const Fallback = <div className="flex min-h-[50vh] items-center justify-center"><Spinner size={28} /></div>;

/** A redirect that keeps the query string (the reminder id a message carried). */
function KeepQuery({ to }: { to: string }) {
  const { search } = useLocation();
  return <Navigate to={`${to}${search}`} replace />;
}

export default function App() {
  return (
    <QueryClientProvider client={queryClient}>
      <ThemeProvider>
        <BrandProvider>
        <I18nProvider>
          <ToastProvider>
            <AuthProvider>
              <BranchProvider>
                <AuthModalProvider>
                  <CartProvider>
                    <Wishes>
                      <LiveOrders />
                      <WebPush />
                      <BrowserRouter>
                        <Suspense fallback={Fallback}>
                          <Routes>
                            <Route element={<Layout />}>
                              <Route index element={<Home />} />
                              <Route path="shop" element={<Shop />} />
                              <Route path="products/:slug" element={<Product />} />
                              <Route path="cart" element={<Cart />} />
                              <Route path="checkout" element={<Checkout />} />
                              <Route path="orders/:id" element={<Order />} />
                              <Route path="deals" element={<DealsPage />} />
                              <Route path="deals/:id" element={<DealPage />} />
                              <Route path="kits" element={<KitsPage />} />
                              <Route path="kits/:slug" element={<KitPage />} />
                              <Route path="alerts" element={<Navigate to="/account/alerts" replace />} />
                              <Route path="auctions" element={<AuctionList />} />
                              <Route path="auctions/lots/:lotId" element={<LotPage />} />
                              <Route path="auctions/:id" element={<AuctionPage />} />
                              <Route path="showrooms" element={<Showrooms />} />
                              <Route path="login" element={<SignInRoute />} />
                              <Route path="pages/:slug" element={<CmsPageView />} />
                              {/* Links in messages (albahar://repeat-orders/…, albahar://running-low?r=…) open the account pages, keeping ?r= */}
                              <Route path="repeat-orders/*" element={<Navigate to="/account/repeat-orders" replace />} />
                              <Route path="running-low" element={<KeepQuery to="/account/running-low" />} />
                              <Route path="account" element={<Account />}>
                                <Route index element={<Overview />} />
                                <Route path="orders" element={<Orders />} />
                                <Route path="repeat-orders" element={<RepeatOrders />} />
                                <Route path="running-low" element={<RunningLow />} />
                                <Route path="addresses" element={<Addresses />} />
                                <Route path="wishlist" element={<Wishlist />} />
                                <Route path="auctions" element={<MyAuctions />} />
                                <Route path="loyalty" element={<Loyalty />} />
                                <Route path="wallet" element={<WalletPage />} />
                                <Route path="invite" element={<InvitePage />} />
                                <Route path="company" element={<CompanyArea />} />
                                <Route path="notifications" element={<Notifications />} />
                                <Route path="support" element={<Support />} />
                                <Route path="profile" element={<Profile />} />
                                <Route path="alerts" element={<Overview />} />
                              </Route>
                              <Route path="*" element={<NotFound />} />
                            </Route>
                          </Routes>
                        </Suspense>
                      </BrowserRouter>
                    </Wishes>
                  </CartProvider>
                </AuthModalProvider>
              </BranchProvider>
            </AuthProvider>
          </ToastProvider>
        </I18nProvider>
        </BrandProvider>
      </ThemeProvider>
    </QueryClientProvider>
  );
}
