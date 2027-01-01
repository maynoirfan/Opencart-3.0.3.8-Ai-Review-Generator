// Run after tests/run.php with the rendered generator.js path as argument.
const assert = require('node:assert/strict');
const source = require('node:fs').readFileSync(process.argv[2], 'utf8');
for (const failed of [false,true])
for (const group of [1,5])
for (const each of [false,true])
for (const total of [1,2,5,10,11,12,13,14,15,37,100]) {
  for (let size = 1; size <= (each ? 3 : total); size++) {
    const handlers = {}, jobs = [];
    function $(selector) {
      return {
        0: {}, on(event, fn) {handlers[selector + event] = fn; return this;},
        val() {return selector === '#rw-group' ? group : selector === '#rw-n' ? total : selector === '#rw-scope' && each ? 'each' : 1;},
        attr(){return this;}, prop(){return this;}, empty(){return this;}, css(){return this;},
        show(){return this;}, hide(){return this;}, scrollTop(){}, append(){},
        appendTo(){}, text(t){return t === undefined ? '' : this;}
      };
    }
    $.getJSON = (_,fn) => fn(Array.from({length:size}, (_,i)=>({id:i+1,name:'Sample'})));
    $.extend = Object.assign;
    $.ajax = ({data,xhrFields}) => {
      jobs.push(data);
      return {
        done(fn) {const progress='{"stage":"Waiting for OpenRouter"}\n';
          assert.equal(data.stream, 1);
          xhrFields.onprogress({target:{responseText:progress.slice(0,7)}});
          xhrFields.onprogress({target:{responseText:progress}});
          if(failed) {
            fn(progress+JSON.stringify({ok:false,error:'OpenRouter HTTP 429',retry:true,wait:30})+'\n');
            return this;
          }
          fn(progress+JSON.stringify({...data,ok:true,added:data.count,duplicates:0,source:'src'+data.product_id})+'\n');return this;},
        fail(){return this;}, always(fn){fn();}
      };
    };
    require('node:vm').runInNewContext(source, {$, window:{confirm:()=>true}, clearTimeout(){}, setInterval(){}, clearInterval(){}, setTimeout:fn=>fn()});
    handlers['#rw-addcatclick']();
    assert.equal(jobs.length,0);
    handlers['#rw-runclick']();
    assert.equal(new Set(jobs.map(j=>j.batch_id)).size,1);
    assert.ok(jobs.every(j=>/^[a-f0-9]{16}$/.test(j.batch_id) && j.count>0 && j.count<=group && j.expected_model==='vendor/paid' && !('attempt' in j)));
    if(failed) {
      assert.equal(jobs.length,1,'Stop on failure even if a previous server version asks for retry');
      continue;
    }
    for(let id=1;id<=size;id++) {
      const part=jobs.filter(j=>j.product_id===id);
      assert.equal(part.reduce((n,j)=>n+j.count,0), each ? total : Math.floor(total/size)+(id<=total%size?1:0));
      assert.ok(part.slice(1).every(j=>j.source==='src'+id));
    }
  }
}
console.log('PASS 506 manual queue distributions and 506 failure stops');

// Reproduce a 16-draft queue. The second request stops before any writes.
for (const outcome of ['length','wrong-batch','transport','twice']) {
  const handlers={}, fields={}, attrs={}, jobs=[];
  let allow=false, budget='auto';
  function $(s) {
    return {
      0:{}, on(event,fn){handlers[s+event]=fn;return this;},
      val(){return s==='#rw-n'?16:s==='#rw-group'?3:s==='#rw-output'?budget:1;},
      text(v){if(v===undefined)return fields[s]||''; fields[s]=v; return this;},
      attr(k,v){attrs[s+k]=v;return this;},
      prop(){return this;}, empty(){return this;}, css(){return this;}, show(){return this;},
      hide(){return this;}, scrollTop(){}, append(){}, appendTo(){}
    };
  }
  $.getJSON=(_,fn)=>fn([{id:211,name:'Fixture'}]);
  $.extend=Object.assign;
  $.ajax=({data})=>{
    jobs.push(data);
    const failure=jobs.length===2 || (jobs.length===4 && outcome==='twice');
    const transport=failure && outcome==='transport';
    const result={batch_id:data.batch_id,product_id:211,source:'snapshot',route:data.expected_model,
      count:data.count,ok:!failure,added:data.count,duplicates:0};
    if(failure) Object.assign(result,{code:'output_limit',error:'cut off'});
    if(failure && outcome==='wrong-batch') result.batch_id='different';
    return {
      done(fn){if(!transport)fn(JSON.stringify(result)+'\n');return this;},
      fail(fn){if(transport)fn({status:0});return this;},always(fn){fn();}
    };
  };
  require('node:vm').runInNewContext(source,{$,window:{confirm:()=>allow},clearTimeout(){},setInterval(){},clearInterval(){},setTimeout:fn=>fn()});
  handlers['#rw-addcatclick']();
  handlers['#rw-runclick']();
  assert.equal(jobs.length,2);
  assert.equal(fields['#rw-saved'],3);
  handlers['#rw-resumeclick']();
  assert.equal(jobs.length,2);
  allow=true;
  if(outcome==='wrong-batch'||outcome==='transport'){
    handlers['#rw-resumeclick']();
    assert.equal(jobs.length,2);
    continue;
  }
  assert.equal(fields['#rw-left'],13);
  assert.equal(fields['#rw-bar'],'18%');
  assert.equal(attrs['#rw-bararia-valuenow'],18);
  assert.match(fields['#rw-resume'],/13/);
  budget='16384';
  handlers['#rw-resumeclick']();
  if(outcome==='twice'){
    assert.equal(fields['#rw-left'],12);
    handlers['#rw-resumeclick']();
  }
  assert.equal(jobs.length,outcome==='twice'?16:15);
  assert.ok(jobs.slice(2).every(j=>j.count===1 && j.product_id===211 && j.source==='snapshot' &&
    j.output_limit==='16384' && j.batch_id===jobs[0].batch_id && j.expected_model===jobs[0].expected_model));
  assert.equal(fields['#rw-saved'],16);
  assert.equal(fields['#rw-left'],0);
  assert.equal(fields['#rw-bar'],'100%');
}
console.log('PASS cutoff recovery, repeated pause, cancellation, stale batch and ambiguous network failure');

// A 10-draft run gets an empty list for product 211 on its second call.
for (const scenario of ['empty','rate','off','exhaust','stop','stale','ten']) {
  const handlers={}, fields={}, jobs=[], delays=[];
  const cap=scenario==='off'?0:scenario==='ten'?10:5;
  function $(s) {
    return {
      0:{}, on(event,fn){handlers[s+event]=fn;return this;},
      val(){return s==='#rw-n'?10:s==='#rw-group'?1:s==='#rw-retry-limit'?cap:'auto';},
      text(v){if(v===undefined)return fields[s]||'';fields[s]=v;return this;},
      prop(){return this;}, empty(){return this;}, attr(){return this;},css(){return this;},
      show(){return this;}, hide(){return this;}, scrollTop(){}, append(){}, appendTo(){}
    };
  }
  $.getJSON=(_,fn)=>fn([{id:211,name:'Sample'}]);
  $.extend=Object.assign;
  $.ajax=({data})=>{
    jobs.push(data);
    const fail=jobs.length===2 || (jobs.length>2 && ['ten','exhaust'].includes(scenario));
    const r={ok:!fail,product_id:211,batch_id:data.batch_id,source:'snapshot',route:data.expected_model,count:1,added:1,duplicates:0};
    if(fail)Object.assign(r,{code:'retryable',wait:scenario==='rate'?45:0,error:'Expected 1 draft, received 0.'});
    if(fail && scenario==='stale')r.source='changed';
    return {done(fn){fn(JSON.stringify(r)+'\n');return this;},fail(){return this;},always(fn){fn();}};
  };
  require('node:vm').runInNewContext(source,{$,window:{confirm:()=>true},clearTimeout(){},setInterval(){},clearInterval(){},
    setTimeout(fn,ms){
      delays.push(ms);
      if (jobs.length===2) {
        assert.equal(fields['#rw-saved'],1);
        assert.equal(fields['#rw-left'],9);
        if(scenario==='stop'){handlers['#rw-stopclick']();return;}
      }
      fn();
    }});
  handlers['#rw-addcatclick']();
  handlers['#rw-runclick']();
  if(['empty','rate'].includes(scenario)){
    assert.equal(jobs.length,11);
    assert.equal(delays[1],scenario==='rate'?45000:3000);
    assert.equal(jobs[2].retry_number,1);
    assert.equal(jobs[3].retry_number,undefined);
    assert.equal(fields['#rw-saved'],10);
    assert.equal(fields['#rw-left'],0);
    assert.equal(fields['#rw-bar'],'100%');
  } else if (['ten','exhaust'].includes(scenario)){
    assert.equal(jobs.length,2+cap);
    assert.deepEqual(delays.slice(1,6),[3000,6000,12000,24000,48000]);
    assert.equal(fields['#rw-left'],9);
    assert.match(fields['#rw-resume'],/9/);
  } else {
    assert.equal(jobs.length,2);
    assert.equal(fields['#rw-left'],9);
  }
  assert.ok(jobs.slice(1).every(j=>j.product_id===211 && j.expected_model==='vendor/paid' && j.source==='snapshot' && j.batch_id===jobs[0].batch_id));
}
console.log('PASS same-model retries, Retry-After, off, limits, cancellation and stale response');

// A five-draft run with groups of two and an initial HTTP 400.
for (const scenario of ['recover','twice','off','stale','policy','repeat-flag']) {
  const handlers={}, fields={}, jobs=[], delays=[];
  const ultra='nvidia/nemotron-3-ultra-550b-a55b:free';
  function $(s) {
    return {
      0:{}, on(event,fn){handlers[s+event]=fn;return this;},
      val(){return s==='#rw-n'?5:s==='#rw-group'?2:s==='#rw-output'?'8192':s==='#rw-retry-limit'?(scenario==='off'?0:5):'auto';},
      text(v){if(v===undefined)return fields[s]||'';fields[s]=v;return this;},
      prop(){return this;}, empty(){return this;}, attr(){return this;},css(){return this;},
      show(){return this;}, hide(){return this;}, scrollTop(){}, append(){}, appendTo(){}
    };
  }
  $.getJSON=(_,fn)=>fn([{id:211,name:'Fixture'}]);
  $.extend=Object.assign;
  $.ajax=({data})=>{
    jobs.push(data);
    const fail=jobs.length===1 || scenario==='twice' || scenario==='repeat-flag';
    const r={ok:!fail,product_id:211,batch_id:data.batch_id,source:'fixture',route:data.expected_model,count:data.count,added:data.count,duplicates:0};
    if(fail) {
      r.error='OpenRouter HTTP 400.';
      if(scenario!=='policy' && (jobs.length===1 || scenario==='repeat-flag')) Object.assign(r,{code:'retryable',wait:0,basic_request:true});
      if(scenario==='stale')r.batch_id='stale';
    }
    return {done(fn){fn(JSON.stringify(r)+'\n');return this;},fail(){return this;},always(fn){fn();}};
  };
  const script=source.replace(/var model = "[^"]+";/, 'var model = '+JSON.stringify(ultra)+';');
  require('node:vm').runInNewContext(script,{$,window:{confirm:()=>true},clearTimeout(){},setInterval(){},clearInterval(){},
    setTimeout(fn,ms){delays.push(ms);if(jobs.length===1)assert.equal(fields['#rw-left'],5);fn();}});
  handlers['#rw-addcatclick']();
  handlers['#rw-runclick']();
  assert.equal(jobs[0].basic_request,undefined);
  assert.ok(jobs.every(j=>j.product_id===211 && j.expected_model===ultra && j.batch_id===jobs[0].batch_id && j.output_limit==='8192'));
  assert.ok(jobs.slice(1).every(j=>j.basic_request==='1' && j.source==='fixture'));
  if(scenario==='recover'){
    assert.deepEqual(jobs.map(j=>j.count),[2,2,2,1]);
    assert.equal(delays[0],3000);
    assert.equal(fields['#rw-retries'],1);
    assert.equal(fields['#rw-saved'],5);
    assert.equal(fields['#rw-left'],0);
  } else {
    assert.equal(jobs.length,['twice','repeat-flag'].includes(scenario)?2:1);
    assert.equal(fields['#rw-saved'],0);
    assert.equal(fields['#rw-left'],5);
  }
}
console.log('PASS five-draft HTTP 400 recovery, repeat rejection, retries off, stale batch and policy stop');

// Three saved, then draft 2 in the next three fails the evidence check.
for (const scenario of ['recover','exhaust','off','stale','capacity']) {
  const handlers={}, fields={}, requests=[], delays=[];
  const retryCap=scenario==='off'?0:2;
  function $(selector) {
    return {
      0:{}, on(event,fn){handlers[selector+event]=fn;return this;},
      val(){return {'#rw-n':10,'#rw-group':3,'#rw-retry-limit':retryCap}[selector] ?? 'auto';},
      text(value){if(value===undefined)return fields[selector]||'';fields[selector]=value;return this;},
      prop(){return this;}, empty(){return this;}, attr(){return this;},css(){return this;},
      show(){return this;}, hide(){return this;}, scrollTop(){}, append(){}, appendTo(){}
    };
  }
  $.getJSON=(_,fn)=>fn([{id:148,name:'Fixture'}]);
  $.extend=Object.assign;
  $.ajax=({data})=>{
    requests.push(data);
    const index=requests.length;
    const invalid=index===2 || (index===3 && ['recover','exhaust'].includes(scenario)) || (index===4 && scenario==='exhaust');
    const reply={ok:!invalid,product_id:148,batch_id:data.batch_id,route:data.expected_model,source:'snapshot',
      count:data.count,added:invalid?0:data.count,duplicates:0};
    const stage={stage:'Checking product and evidence',elapsed_ms:36183,reply_bytes:317,finish:'stop'};
    if (invalid) {
      Object.assign(reply,{code:'retryable',wait:0,error:index===2?'Draft 2 evidence did not match.':'Invalid draft JSON.'});
      if (index===2 && scenario!=='capacity') reply.retry_singles=true;
      if (scenario==='capacity') reply.wait=45;
      if (scenario==='stale') reply.source='changed';
    }
    return {
      done(fn){fn(JSON.stringify(stage)+'\n'+JSON.stringify(reply)+'\n');return this;},
      fail(){return this;}, always(fn){fn();}
    };
  };
  require('node:vm').runInNewContext(source,{$,window:{confirm:()=>true},clearTimeout(){},setInterval(){},clearInterval(){},
    setTimeout(fn,ms){
      delays.push(ms);
      if (requests.length===2) {
        assert.equal(fields['#rw-saved'],3);
        assert.equal(fields['#rw-left'],7);
      }
      fn();
    }});
  handlers['#rw-addcatclick']();
  handlers['#rw-runclick']();
  assert.match(fields['#rw-calls'],new RegExp('up to '+(4+10*retryCap)+' including retries'));
  assert.match(fields['#rw-log'],/finish stop \| reply 317 bytes \| server \+36\.2s/);
  assert.ok(requests.slice(1).every(r=>r.product_id===148 && r.expected_model===requests[0].expected_model
    && r.batch_id===requests[0].batch_id && r.source==='snapshot'));
  if (scenario==='recover') {
    assert.deepEqual(requests.map(r=>r.count),[3,3,1,1,1,1,3,1]);
    assert.deepEqual(requests.map(r=>r.retry_number),[undefined,undefined,1,2,1,1,undefined,undefined]);
    assert.equal(fields['#rw-saved'],10);
    assert.equal(fields['#rw-left'],0);
  } else if (scenario==='capacity') {
    assert.deepEqual(requests.map(r=>r.count),[3,3,3,3,1]);
    assert.ok(delays.includes(45000));
    assert.equal(fields['#rw-saved'],10);
  } else {
    assert.deepEqual(requests.map(r=>r.count),scenario==='exhaust'?[3,3,1,1]:[3,3]);
    assert.equal(fields['#rw-saved'],3);
    assert.equal(fields['#rw-left'],7);
    if (scenario==='exhaust') {
      assert.match(fields['#rw-resume'],/7/);
      handlers['#rw-resumeclick']();
      assert.ok(requests.slice(4).every(r=>r.count===1 && r.retry_number===undefined));
      assert.equal(fields['#rw-saved'],10);
    }
  }
}
console.log('PASS evidence and JSON group recovery, inherited retry counts, provider wait, and seven-draft resume');

// Genuine Feedback product search must read #rw-psearch, not the generator #rw-search field.
{
  const genuine = require('node:fs').readFileSync(process.argv[2].replace(/generator\.js$/, 'genuine.js'), 'utf8');
  const handlers = {}, fields = { '#rw-psearch': 'Note', '#rw-pid': '' };
  let shown = false;
  function $(selector) {
    const key = selector && selector.key ? selector.key : (typeof selector === 'string' ? selector : '#rw-psearch');
    const api = {
      key,
      on(event, fn) { handlers[key + event] = fn; return api; },
      val(v) { if (v === undefined) return fields[key] || ''; fields[key] = v; return api; },
      hide() { if (key === '#rw-presults') shown = false; return api; },
      show() { if (key === '#rw-presults') shown = true; return api; },
      empty() { return api; },
      toggle(v) { if (key === '#rw-presults') shown = !!v; return api; },
      text(v) { if (v !== undefined) fields[key] = v; return api; },
      append() { return api; },
      appendTo() { return api; }
    };
    return api;
  }
  $.trim = (v) => String(v || '').trim();
  $.getJSON = (_, fn) => fn([{ id: 148, name: 'Notebook' }]);
  require('node:vm').runInNewContext(genuine, { $, setTimeout: (fn) => fn(), clearTimeout() {} });
  handlers['#rw-psearchinput'].call($('#rw-psearch'));
  assert.equal(shown, true, 'Genuine search shows matching products');
}
console.log('PASS genuine feedback product search');
