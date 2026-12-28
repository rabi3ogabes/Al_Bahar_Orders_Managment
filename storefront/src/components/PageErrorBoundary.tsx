import { Component, type ErrorInfo, type ReactNode } from 'react';
import { RotateCw } from 'lucide-react';
import { useI18n } from '../lib/i18n';
import { Button, EmptyState } from './ui';

/**
 * A page that fails while drawing, or whose code could not be fetched (a new release went out while the tab was open), shows a calm
 * "We hit a snag" with a reload button inside the store's header and footer, instead of a blank screen. Going to another address clears it.
 */
export class PageErrorBoundary extends Component<{ resetKey: string; children: ReactNode }, { failed: boolean }> {
  state = { failed: false };

  static getDerivedStateFromError() { return { failed: true }; }

  componentDidCatch(error: Error, info: ErrorInfo) {
    if (import.meta.env.DEV) console.error(error, info.componentStack);
  }

  componentDidUpdate(prev: { resetKey: string }) {
    if (prev.resetKey !== this.props.resetKey && this.state.failed) this.setState({ failed: false });
  }

  render() { return this.state.failed ? <PageBroken /> : this.props.children; }
}

function PageBroken() {
  const { t } = useI18n();
  return (
    <div className="wrap py-10" role="alert">
      <EmptyState heading="h1" title={t('error.title')} text={t('error.page_broken')}
        action={<Button onClick={() => window.location.reload()}><RotateCw size={16} aria-hidden="true" />{t('action.reload')}</Button>} />
    </div>
  );
}
