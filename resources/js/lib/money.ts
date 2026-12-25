/** Cents to rand, the way South Africans write it. */
export const rand = (cents: number) =>
    `R${(cents / 100)
        .toFixed(cents % 100 === 0 ? 0 : 2)
        .replace(/\B(?=(\d{3})+(?!\d))/g, ' ')}`;
