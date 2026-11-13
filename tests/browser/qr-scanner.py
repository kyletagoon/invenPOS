from pathlib import Path
import os,shutil,subprocess,time
from playwright.sync_api import sync_playwright
# Requires a running app, an existing QA login, Playwright, and Chromium.
# Only camera frames are synthetic; decoding uses the shipped scanner and worker.
root=Path(__file__).resolve().parents[2]
svg=subprocess.check_output([os.environ.get('PHP_BIN','php'),'-r',
    'require "vendor/autoload.php"; echo App\\Services\\QrCode::svg("SCAN-SMALL-12345", 290);'],cwd=root,text=True)
base=os.environ.get('POS_QA_URL','http://127.0.0.1:8000').rstrip('/')
username=os.environ['POS_QA_USERNAME']
password=os.environ['POS_QA_PASSWORD']
with sync_playwright() as p:
 b=p.chromium.launch(executable_path=os.environ.get('CHROMIUM_BIN') or shutil.which('chromium'),headless=True,args=['--no-sandbox'])
 page=b.new_page(ignore_https_errors=True);page.set_default_timeout(20000);errors=[];workers=[];page.on('pageerror',lambda e:errors.append(str(e)));page.on('worker',lambda w:workers.append(w.url))
 page.goto(base+'/login',wait_until='domcontentloaded');page.locator('[name=username]').fill(username);page.locator('[name=password]').fill(password);page.locator('button[type=submit]').click();page.wait_for_url('**/dashboard',wait_until='domcontentloaded')
 page.goto(base+'/pos',wait_until='domcontentloaded')
 # Real canvas video stream, real jsQR decoder and real Web Worker. No physical camera.
 page.evaluate('''() => {
   window.BarcodeDetector=undefined;
   window.cameraCanvas=document.createElement('canvas');cameraCanvas.width=1920;cameraCanvas.height=1080;
   const ctx=cameraCanvas.getContext('2d');ctx.fillStyle='white';ctx.fillRect(0,0,1920,1080);
   setInterval(()=>{ctx.fillStyle='white';ctx.fillRect(0,0,1,1);},33);
   window.cameraStream=cameraCanvas.captureStream(30);window.track=cameraStream.getVideoTracks()[0];
   window.zoomCalls=[];window.zoom=1;
   track.getCapabilities=()=>({zoom:{min:1,max:4,step:0.1},focusMode:['continuous'],torch:true});
   track.getSettings=()=>({zoom:window.zoom});
   track.applyConstraints=async c=>{zoomCalls.push(c);if(c.advanced?.[0]?.zoom)window.zoom=c.advanced[0].zoom;};
   navigator.mediaDevices.getUserMedia=async ()=>cameraStream;
   window.results=[];
 }''')
 def blank():
  page.evaluate("() => {const c=cameraCanvas.getContext('2d');c.fillStyle='white';c.fillRect(0,0,1920,1080);}")
 def draw(size,x,y,invert=False):
  page.evaluate('''async ({svg,size,x,y,invert}) => {
    const im=new Image();im.src='data:image/svg+xml;charset=utf-8,'+encodeURIComponent(svg);
    await im.decode();const ctx=cameraCanvas.getContext('2d');ctx.imageSmoothingEnabled=false;
    ctx.drawImage(im,x,y,size,size);
    if(invert) {x-=24;y-=24;size+=48;const d=ctx.getImageData(x,y,size,size);for(let i=0;i<d.data.length;i+=4)for(let j=0;j<3;j++)d.data[i+j]=255-d.data[i+j];ctx.putImageData(d,x,y);}
  }''',{'svg':svg,'size':size,'x':x,'y':y,'invert':invert})
 def open_scan():
  # Recreate a stream when the previous scanner correctly stopped its tracks.
  page.evaluate('''() => {cameraStream=cameraCanvas.captureStream(30);track=cameraStream.getVideoTracks()[0];
    track.getCapabilities=()=>({zoom:{min:1,max:4,step:0.1},focusMode:['continuous'],torch:true});
    track.getSettings=()=>({zoom:window.zoom});track.applyConstraints=async c=>{zoomCalls.push(c);if(c.advanced?.[0]?.zoom)window.zoom=c.advanced[0].zoom;};
    InvenScan.open('Test QR',text=>results.push(text));}''')
  page.wait_for_function("document.getElementById('scanMsg')?.textContent.includes('Hold steady')")
 # Small central QR (87 pixels in a 1920x1080 camera frame).
 open_scan();page.wait_for_timeout(2300)
 assert page.evaluate('zoomCalls.some(c=>c.advanced?.[0]?.focusMode==="continuous")')
 assert page.evaluate('zoomCalls.some(c=>c.advanced?.[0]?.zoom>1)'), 'autozoom not requested'
 page.locator('#scanZoom').fill('1.8');page.locator('#scanZoom').dispatch_event('input');assert not page.locator('#scanAutoZoom').is_checked()
 start=time.monotonic();draw(87,916,496)
 page.wait_for_function("document.getElementById('scanMsg')?.textContent==='QR code found'")
 assert page.evaluate("() => {const c=document.getElementById('scanOverlay');return c.getContext('2d').getImageData(0,0,c.width,c.height).data.some((v,i)=>i%4===3 && v>0);}"), 'green outline missing'
 page.wait_for_function('results.length===1');print('small centered:',round((time.monotonic()-start)*1000),'ms')
 assert page.evaluate('results[0]')=='SCAN-SMALL-12345';page.wait_for_function("track.readyState==='ended'")
 page.wait_for_timeout(400);blank();open_scan();start=time.monotonic();draw(174,80,100)
 page.wait_for_function('results.length===2');print('off-center:',round((time.monotonic()-start)*1000),'ms')
 page.wait_for_timeout(400);blank();open_scan();start=time.monotonic();draw(174,80,100,True)
 page.wait_for_function('results.length===3');print('inverted off-center:',round((time.monotonic()-start)*1000),'ms')
 # Native detector path remains available and does not create another worker.
 page.wait_for_timeout(400);blank()
 page.evaluate("""() => {window.nativeHit=false;window.BarcodeDetector=class {
   static async getSupportedFormats(){return ['qr_code'];}
   async detect(){return window.nativeHit ? [{rawValue:'SCAN-SMALL-12345',cornerPoints:[{x:80,y:100},{x:254,y:100},{x:254,y:274},{x:80,y:274}]}] : [];}
 };}""")
 worker_count=len(workers);open_scan();page.evaluate('nativeHit=true')
 page.wait_for_function('results.length===4');assert len(workers)==worker_count
 # Browsers without Worker still decode via the bundled main-thread fallback.
 page.wait_for_timeout(400);blank()
 page.evaluate('() => {window.BarcodeDetector=undefined;window.savedWorker=window.Worker;window.Worker=undefined;}')
 open_scan();draw(174,873,453);page.wait_for_function('results.length===5')
 page.evaluate('() => {window.Worker=window.savedWorker;}')
 # Switching real video streams uses exact device IDs, stops the old camera,
 # remembers successful choices, and recovers from unplugged saved devices.
 page.wait_for_timeout(400);blank()
 page.evaluate("""() => {
   window.cameraRequests=[];window.cameraTracks=[];window.focusRequests=[];
   navigator.mediaDevices.enumerateDevices=async()=>[
     {kind:'videoinput',deviceId:'fixed',label:'Built-in fixed focus'},
     {kind:'videoinput',deviceId:'usb',label:'USB autofocus webcam'},
     {kind:'audioinput',deviceId:'mic',label:'Microphone'}];
   navigator.mediaDevices.getUserMedia=async constraints=>{
     cameraRequests.push(constraints);const id=constraints.video.deviceId?.exact || 'fixed';
     if(id==='unplugged')throw new DOMException('unplugged','OverconstrainedError');
     const s=cameraCanvas.captureStream(30),t=s.getVideoTracks()[0];cameraTracks.push(t);
     t.getCapabilities=()=>id==='usb'?{focusMode:['continuous']}:{};
     t.getSettings=()=>({deviceId:id});
     t.applyConstraints=async c=>focusRequests.push({id,constraints:c});return s;
   };
   InvenScan.open('Camera selection',t=>results.push(t));
 }""")
 page.wait_for_function("document.querySelectorAll('#scanCamera option').length===3")
 page.locator('#scanCamera').select_option('usb')
 page.wait_for_function("localStorage.getItem('invenpos.qr-camera')==='usb' && document.getElementById('scanMsg').textContent.includes('Hold steady')")
 assert page.evaluate("cameraRequests.at(-1).video.deviceId.exact==='usb'")
 assert page.evaluate("cameraTracks[0].readyState==='ended'")
 assert page.evaluate("focusRequests.some(r=>r.id==='usb' && r.constraints.advanced[0].focusMode==='continuous')")
 page.locator('#scanModal .btn-close').click();page.wait_for_timeout(400)
 page.evaluate("InvenScan.open('Remembered camera',t=>results.push(t))")
 page.wait_for_function("document.getElementById('scanMsg')?.textContent.includes('Hold steady')")
 assert page.locator('#scanCamera').input_value()=='usb'
 assert page.evaluate("cameraRequests.at(-1).video.deviceId.exact==='usb'")
 page.locator('#scanCamera').select_option('fixed')
 page.wait_for_function("localStorage.getItem('invenpos.qr-camera')==='fixed' && document.getElementById('scanMsg').textContent.includes('Hold steady')")
 assert page.locator('#scanZoomTools').is_hidden()
 page.locator('#scanCamera').select_option('')
 page.wait_for_function("!localStorage.getItem('invenpos.qr-camera') && document.getElementById('scanMsg').textContent.includes('Hold steady')")
 page.locator('#scanModal .btn-close').click();page.wait_for_timeout(400)
 page.evaluate("() => {localStorage.setItem('invenpos.qr-camera','unplugged');InvenScan.open('Unplugged camera',t=>results.push(t));}")
 page.wait_for_function("document.getElementById('scanMsg')?.textContent.includes('Hold steady')")
 assert page.locator('#scanCamera').input_value()==''
 assert page.evaluate("!localStorage.getItem('invenpos.qr-camera')")
 assert page.evaluate("!cameraRequests.at(-1).video.deviceId")
 page.locator('#scanModal .btn-close').click();page.wait_for_timeout(400)
 # Cancel while camera permission request is pending; late stream must be stopped.
 page.wait_for_timeout(400);blank()
 page.evaluate("() => {window.lateResolve=null;navigator.mediaDevices.getUserMedia=()=>new Promise(r=>lateResolve=r);InvenScan.open('Cancel test',t=>results.push(t));}")
 page.locator('#scanModal .btn-close').click();page.wait_for_timeout(400)
 page.evaluate("() => {const late=cameraCanvas.captureStream(30);window.lateTrack=late.getVideoTracks()[0];lateResolve(late);}")
 page.wait_for_function("lateTrack.readyState==='ended'")
 # Denied camera leaves the photo fallback usable and really decodes the image.
 page.evaluate("() => {navigator.mediaDevices.getUserMedia=async()=>{throw new Error('denied')};InvenScan.open('Photo fallback',t=>results.push(t));}")
 page.wait_for_function("document.getElementById('scanMsg')?.textContent.includes('Could not start')")
 assert page.locator('#scanFile').count()==1
 # Rasterize our known QR with a quiet zone for the photo input.
 data=page.evaluate('''async svg=>{const im=new Image();im.src='data:image/svg+xml;charset=utf-8,'+encodeURIComponent(svg);await im.decode();const c=document.createElement('canvas');c.width=c.height=400;const ctx=c.getContext('2d');ctx.fillStyle='white';ctx.fillRect(0,0,400,400);ctx.drawImage(im,50,50,300,300);return c.toDataURL('image/png').split(',')[1];}''',svg)
 import base64
 page.locator('#scanFile').set_input_files({'name':'qr.png','mimeType':'image/png','buffer':base64.b64decode(data)})
 page.wait_for_function('results.length===6')
 assert all(v=='SCAN-SMALL-12345' for v in page.evaluate('results'))
 assert any('/js/qr-worker.js' in url for url in workers),workers
 assert not errors,errors
 print('PASS worker/native/main-thread paths, camera zoom constraints, highlight, cleanup, photo fallback, no page errors')
 b.close()
