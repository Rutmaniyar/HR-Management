// Loopback-only license delivery test. Requires PHP with curl, Node and OpenSSL.
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const https = require('node:https');
const assert = require('node:assert/strict');
const {execFile} = require('node:child_process');
const run = require('node:util').promisify(execFile);
const root = path.resolve(__dirname, '..');
const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'openhr-license-'));
const env = {...process.env, OPENHR_LICENSE_DIRECTORY:path.join(tmp,'published'), OPENHR_LICENSE_ID:'local_test',
  OPENHR_LICENSE_PRIVATE_KEY_FILE:path.join(tmp,'owner.pem'), OPENHR_LICENSE_TOKEN:'test-only'};
const options = {cwd:tmp,env};
const read = file => fs.readFileSync(path.join(tmp,file),'utf8');
const php = (...args) => run('php',['-d','curl.cainfo=server.crt',...args],options);
const publish = (...args) => php(path.join(root,'tools/licensing/publish.php'),args[0],env.OPENHR_LICENSE_ID,...args.slice(1));
const refresh = () => php('cron/license.php');
let server;
async function main(){
  for(const dir of ['published','storage','cron','app/Services']) fs.mkdirSync(path.join(tmp,dir),{recursive:true});
  for(const file of ['cron/license.php','app/Services/LicenseService.php']) fs.copyFileSync(path.join(root,file),path.join(tmp,file));
  const openssl = (...args) => run(env.OPENSSL || 'openssl',args,options);
  await openssl('req','-newkey','rsa:2048','-nodes','-x509','-days','1','-keyout','server.pem','-out','server.crt',
    '-subj','/CN=localhost','-addext','subjectAltName=IP:127.0.0.1');
  await openssl('genpkey','-algorithm','RSA','-pkeyopt','rsa_keygen_bits:2048','-out','owner.pem');
  env.OPENHR_LICENSE_PUBLIC_KEY_PEM=(await openssl('pkey','-in','owner.pem','-pubout')).stdout;
  let mode='normal';
  server=https.createServer({key:read('server.pem'),cert:read('server.crt')},(req,res)=>{
    if(req.headers.authorization!=='Bearer test-only') return res.writeHead(401).end();
    if(mode==='redirect' && req.url==='/local_test.json') return res.writeHead(302,{Location:'/redirected'}).end();
    if(mode==='invalid') return res.end('{}');
    if(mode==='large') return res.end('x'.repeat(20000));
    res.end(read('published/local_test.json'));
  });
  await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
  env.OPENHR_LICENSE_URL='https://127.0.0.1:'+server.address().port+'/local_test.json';
  await publish('issue','1');
  assert.match((await refresh()).stdout,/active/);
  const previous=read('storage/license.json');
  for(mode of ['redirect','invalid','large']){
    await assert.rejects(refresh());
    assert.equal(read('storage/license.json'),previous);
  }
  mode='normal';
  await publish('suspend');
  assert.match((await refresh()).stdout,/suspended/);
  await publish('reactivate');
  assert.match((await refresh()).stdout,/active/);
  await new Promise(resolve=>server.close(resolve));
  await assert.rejects(refresh());
  assert.equal(read('storage/license.json'),read('published/local_test.json'));
  console.log('License HTTPS, bearer, redirects, size cap, invalid document, suspension, recovery and outage passed.');
}
main().catch(error=>{ console.error(error.message); process.exitCode=1; }).finally(()=>{
  if(server?.listening)server.close();
  fs.rmSync(tmp,{recursive:true,force:true});
});
