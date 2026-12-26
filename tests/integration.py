"""HTTP end-to-end API tests using a temporary copy, never real customer data."""
import http.cookiejar
import json
import os
from pathlib import Path
import shutil
import socket
import subprocess
import tempfile
import time
import unittest
import urllib.error
import urllib.request

ROOT = Path(__file__).resolve().parents[1]

class Client:
    def __init__(self, base):
        self.base = base
        self.http = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.csrf = self.call('session')['csrf']

    def call(self, action, body=None, expected=200, csrf=True):
        headers = {}
        if body is not None:
            headers = {'Content-Type':'application/json','X-CSRF-Token': self.csrf if csrf else 'bad'}
        req = urllib.request.Request(self.base+'/api.php?action='+action, data=None if body is None else json.dumps(body).encode(), headers=headers)
        try:
            response = self.http.open(req,timeout=10)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            data=json.load(response)
            assert response.code==expected, (action,response.code,expected,data)
        if expected==200:
            value=data['data']
            if isinstance(value,dict) and 'csrf' in value: self.csrf=value['csrf']
            return value
        return data

    def login(self, role, password):
        return self.call('login',{'email':role+'@zone.test','password':password})['user']

class Integration(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp=tempfile.TemporaryDirectory()
        cls.root=Path(cls.tmp.name)
        for folder in ['src','public','bin']: shutil.copytree(ROOT/folder,cls.root/folder)
        shutil.copy(ROOT/'router.php',cls.root/'router.php')
        env=dict(os.environ,APP_ENV='local',OPENROUTER_API_KEY='',OPENROUTER_MODEL='')
        seeded=subprocess.check_output(['php','bin/seed.php'],cwd=cls.root,env=env,text=True)
        cls.passwords={line.split()[0].split('@')[0]:line.split()[1] for line in seeded.splitlines() if '@zone.test' in line}
        with socket.socket() as s: s.bind(('127.0.0.1',0)); port=s.getsockname()[1]
        cls.base=f'http://127.0.0.1:{port}'
        cls.server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t','public','router.php'],cwd=cls.root,env=env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
        for _ in range(100):
            try:
                urllib.request.urlopen(cls.base,timeout=.5).close();break
            except OSError: time.sleep(.05)
        else: raise RuntimeError('Server failed to start')

    @classmethod
    def tearDownClass(cls):
        cls.server.terminate(); cls.server.wait(timeout=5); cls.tmp.cleanup()

    def test_complete_workflow_and_security(self):
        guest=Client(self.base); customer=Client(self.base); admin=Client(self.base); operator=Client(self.base)
        self.assertEqual(len(guest.call('products')),6)
        self.assertEqual(guest.call('products&q=krakn')[0]['name'],'Tactical Kraken Patch')
        guest.call('admin',expected=401)
        guest.call('register',{'name':'Guest','email':'guest@example.test','password':'long-test-password'},expected=403,csrf=False)
        u=customer.login('customer',self.passwords['customer']); self.assertNotIn('password_hash',u)
        admin.login('admin',self.passwords['admin']);operator.login('operator',self.passwords['operator'])
        customer.call('admin',expected=403)
        payload={'name':'Test patch','category':'Patches','price':1200,'stock':3,'description':'Test only','aliases':'sample'}
        customer.call('product.save',payload,expected=403)
        p=admin.call('product.save',payload); self.assertEqual(p['stock'],3)
        admin.call('product.save',dict(payload,id=p['id'],stock=4))
        customer.call('order',{'items':[{'id':p['id'],'qty':5}]},expected=409)
        order=customer.call('order',{'items':[{'id':p['id'],'qty':2,'price':1}]}); self.assertEqual(order['total'],2400)
        self.assertEqual(len(customer.call('orders')),1)
        self.assertEqual(next(x for x in guest.call('products') if x['id']==p['id'])['stock'],2)
        admin.call('product.delete',{'id':p['id']})
        c=customer.call('conversation.new',{}); cid=c['id']
        c=customer.call('conversation.send',{'id':cid,'text':'Чи є кракен?'});self.assertIn('$14.00',c['messages'][-1]['text'])
        other=Client(self.base); other.call('register',{'name':'Other','email':'other@example.test','password':'long-test-password','role':'admin'})
        self.assertEqual(other.call('session')['user']['role'],'customer')
        self.assertEqual(other.call('conversations'),[])
        other.call('conversation.send',{'id':cid,'text':'intrusion'},expected=403)
        operator.call('conversation.send',{'id':cid,'text':'intrusion'},expected=403)
        c=customer.call('conversation.send',{'id':cid,'text':'Хочу оператора'});self.assertEqual(c['status'],'waiting');self.assertEqual(c['summary']['customer_intent'],'Чи є кракен?')
        self.assertEqual(operator.call('conversations')[0]['id'],cid)
        operator.call('conversation.take',{'id':cid});c=operator.call('conversation.send',{'id':cid,'text':'Вітаю! Чим допомогти?'});self.assertEqual(c['messages'][-1]['role'],'operator')
        self.assertEqual(customer.call('conversations')[0]['status'],'human')
        operator.call('conversation.close',{'id':cid});customer.call('conversation.send',{'id':cid,'text':'again'},expected=409)
        admin.call('prompt.save',{'text':'Use concise language.'}); r=admin.call('prompt.test',{'text':'Kraken','prompt':'Be concise','consent':False});self.assertEqual(r['mode'],'offline')
        self.assertNotIn('password_hash',json.dumps(admin.call('admin')))
        customer.call('logout',{});customer.call('orders',expected=401)
        for path in ['/storage/state.json','/.env','/src/Assistant.php']:
            with self.assertRaises(urllib.error.HTTPError) as e: urllib.request.urlopen(self.base+path)
            self.assertEqual(e.exception.code,404)
        with urllib.request.urlopen(self.base) as response: self.assertIn("frame-ancestors 'none'",response.headers['Content-Security-Policy'])

if __name__=='__main__': unittest.main(verbosity=2)
