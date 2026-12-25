// A loopback-only SMTP sink. The application never receives a production address or password.
const {createServer} = require('node:net');
const {execFile} = require('node:child_process');
const assert = require('node:assert/strict');
let body = '';
const sink = createServer(socket=>{
  socket.setEncoding('utf8');
  socket.setTimeout(5000,()=>socket.destroy());
  socket.write('220 localhost ESMTP\r\n');
  let buffer = '', data = false;
  socket.on('data',chunk=>{
    buffer += chunk;
    while (buffer.includes('\r\n')) {
      const index = buffer.indexOf('\r\n');
      const line = buffer.slice(0,index);
      buffer = buffer.slice(index+2);
      if (data && line!=='.') { body+=line+'\n'; continue; }
      data = line==='DATA';
      if (line==='QUIT') socket.end('221 Bye\r\n');
      else socket.write(data?'354 Continue\r\n':'250 OK\r\n');
    }
  });
});
sink.listen(0,'127.0.0.1',()=>{
  const script = 'require "vendor/autoload.php"; require "app/Core/Security.php"; require "app/Core/Mailer.php"; '+
    '$send = new ReflectionMethod(App\\Core\\Mailer::class,"smtp"); '+
    'if (!$send->invoke(null,["host"=>"127.0.0.1","port"=>'+sink.address().port+',"encryption"=>"none","from_email"=>"qa@openhr.test","from_name"=>"OpenHR"],'+
    '"test@openhr.test","Reset test","Synthetic reset message")) exit(1);';
  execFile('php',['-r',script],{timeout:10000},err=>{
    sink.close();
    if (err) throw err;
    assert.match(body,/Subject: Reset test/);
    assert.match(body,/Synthetic reset message/);
    console.log('PHPMailer delivery to local SMTP sink passed.');
  });
});
