export const PAYMENT_MODES = [{ id: 'cash', name: 'Cash' }, { id: 'online', name: 'Online / UPI' }];

/** Same as StoreSupplierPaymentRequest::MODES. */
export const SUPPLIER_MODES = [...PAYMENT_MODES, { id: 'cheque', name: 'Cheque' }];
