/** Currencies an apartment can use. */
export type Currency = 'USD' | 'EUR' | 'TRY' | 'GBP';

/** Adds the per-apartment currency to an apartment row or payload. */
export type WithCurrency<T> = T & { currency?: Currency };
