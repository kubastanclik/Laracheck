// Cart widget used by the source map tests.
export function renderCart(cart) {
  const count = cart.items.length;

  return 'Items: ' + count + ', total: ' + cart.summary.total;
}

export function boot() {
  document.querySelector('#cart').textContent = renderCart(window.cartData);
}
