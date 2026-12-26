import test from 'node:test';
import assert from 'node:assert/strict';
import {money,categoryImage,cartItems} from '../public/assets/utils.js';
test('USD cents formatting',()=>assert.equal(money(1400),'$14.00'));
test('Image category whitelist',()=>assert.equal(categoryImage('../private'),'equipment'));
test('Cart excludes missing products and invalid quantities',()=>assert.deepEqual(cartItems({a:2,b:1,c:-1},[{id:'a'},{id:'c'}]),[{product:{id:'a'},qty:2}]));
