export const money = cents => new Intl.NumberFormat('en-US',{style:'currency',currency:'USD'}).format(cents/100);
export const categoryImage = category => ({Equipment:'equipment',Patches:'patches',Apparel:'apparel'}[category] || 'equipment');
export function cartItems(cart, products) {
  return Object.entries(cart).flatMap(([id,qty])=>{
    const product=products.find(p=>p.id===id);
    return product && Number.isInteger(qty) && qty>0 ? [{product,qty}] : [];
  });
}
