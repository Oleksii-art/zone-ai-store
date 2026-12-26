"""Optional Chromium smoke test for the real DOM and customer/staff journeys."""
import os
from pathlib import Path
import shutil
import socket
import subprocess
import tempfile
import time
import urllib.request
from playwright.sync_api import sync_playwright, expect

ROOT=Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory() as directory:
    root=Path(directory)
    for folder in ['src','public','bin']: shutil.copytree(ROOT/folder,root/folder)
    shutil.copy(ROOT/'router.php',root/'router.php')
    env=dict(os.environ,APP_ENV='local',OPENROUTER_API_KEY='',OPENROUTER_MODEL='')
    result=subprocess.check_output(['php','bin/seed.php'],cwd=root,env=env,text=True)
    passwords={line.split()[0].split('@')[0]:line.split()[1] for line in result.splitlines() if '@zone.test' in line}
    with socket.socket() as s: s.bind(('127.0.0.1',0)); port=s.getsockname()[1]
    base=f'http://127.0.0.1:{port}'
    server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t','public','router.php'],cwd=root,env=env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
    try:
        for _ in range(100):
            try: urllib.request.urlopen(base,timeout=.5).close(); break
            except OSError: time.sleep(.05)
        with sync_playwright() as p:
            options={'headless':True}
            if os.getenv('CHROMIUM_PATH'): options['executable_path']=os.environ['CHROMIUM_PATH']
            browser=p.chromium.launch(**options)
            customer=browser.new_page(viewport={'width':1440,'height':1000})
            errors=[];customer.on('pageerror',lambda e:errors.append(str(e)))
            customer.goto(base);expect(customer.get_by_role('heading',name='EQUIPPED FOR THE EVERYDAY.')).to_be_visible()
            if os.getenv('SCREENSHOT_PATH'): customer.screenshot(path=os.environ['SCREENSHOT_PATH'],full_page=True)
            customer.get_by_role('link',name='Explore collection').click();customer.get_by_role('searchbox').fill('krakn')
            expect(customer.get_by_role('button',name='Tactical Kraken Patch')).to_be_visible();customer.get_by_role('button',name='Tactical Kraken Patch').click()
            customer.get_by_role('button',name='Add to bag').click();expect(customer.get_by_role('link',name='Bag (1)')).to_be_visible()
            customer.get_by_role('link',name='Account',exact=True).click();customer.get_by_label('Email').fill('customer@zone.test');customer.get_by_label('Password').fill(passwords['customer']);customer.get_by_role('button',name='Sign in').click();expect(customer.get_by_role('heading',name='Your account')).to_be_visible()
            customer.get_by_role('link',name='Your conversations').click();customer.get_by_role('button',name='New conversation').click();customer.get_by_role('textbox',name='Message').fill('Чи є кракен?');customer.get_by_role('button',name='Send message').click();expect(customer.get_by_text('Є в наявності.',exact=False)).to_be_visible()
            customer.get_by_role('button',name='Request operator').click();expect(customer.locator('.chat-head .tag')).to_have_text('waiting')
            operator=browser.new_page();operator.goto(base+'/#account');operator.get_by_label('Email').fill('operator@zone.test');operator.get_by_label('Password').fill(passwords['operator']);operator.get_by_role('button',name='Sign in').click();operator.get_by_role('button',name='Take conversation').click();operator.get_by_role('textbox',name='Message').fill('Hello from the operator.');operator.get_by_role('button',name='Send message').click();expect(customer.get_by_text('Hello from the operator.',exact=False)).to_be_visible(timeout=10000)
            admin=browser.new_page();admin.goto(base+'/#account');admin.get_by_label('Email').fill('admin@zone.test');admin.get_by_label('Password').fill(passwords['admin']);admin.get_by_role('button',name='Sign in').click();admin.get_by_role('link',name='Products',exact=True).click();admin.get_by_role('button',name='Add product').click();admin.get_by_label('Product name').fill('Browser test patch');admin.get_by_label('Description').fill('Test description');admin.get_by_label('Price (USD)').fill('12.50');admin.get_by_label('Stock').fill('3');admin.get_by_role('button',name='Save product').click();expect(admin.get_by_role('cell',name='Browser test patch')).to_be_visible()
            admin.get_by_role('link',name='AI Studio').click();admin.get_by_role('button',name='Run test').click();expect(admin.get_by_text('offline',exact=True)).to_be_visible()
            mobile=browser.new_page(viewport={'width':390,'height':844},is_mobile=True,has_touch=True);mobile.goto(base);expect(mobile.get_by_role('heading',name='EQUIPPED FOR THE EVERYDAY.')).to_be_visible();assert mobile.evaluate('document.documentElement.scrollWidth <= innerWidth'), 'Mobile horizontal overflow'
            assert not errors, errors
            browser.close()
            print('PASS Chromium: storefront, typo search, cart, sign-in, bilingual chat, human handoff, admin product creation, AI Studio, mobile width')
    finally:
        server.terminate();server.wait(timeout=5)
