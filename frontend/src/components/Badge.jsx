export default function Badge({ tone = 'success', children }) {
  return <span className={'badge badge--' + tone}>{children}</span>;
}

export const STATUS_TONE = {
  approved: 'success', pending: 'warning', rejected: 'error', active: 'success',
  suspended: 'error', open: 'success', funded: 'success', completed: 'success',
  distributed: 'success', failed: 'error', closed: 'info', cancelled: 'error',
};
