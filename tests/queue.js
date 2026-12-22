// Run after tests/run.php with the rendered generator.js path as argument.
const assert = require('node:assert/strict');
const source = require('node:fs').readFileSync(process.argv[2], 'utf8');
for (const each of [false,true])
for (const total of [1,2,5,10,11,12,13,14,15,37,100]) {
  for (let size = 1; size <= (each ? 3 : total); size++) {
    const handlers = {}, jobs = [];
    function $(selector) {
      return {
        0: {}, on(event, fn) {handlers[selector + event] = fn; return this;},
        val() {return selector === '#rw-n' ? total : selector === '#rw-scope' && each ? 'each' : 1;},
        prop(){return this;}, empty(){return this;}, css(){return this;},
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
          fn(progress+JSON.stringify({...data,ok:true,added:data.count,duplicates:0,source:'src'+data.product_id})+'\n');return this;},
        fail(){return this;}, always(fn){fn();}
      };
    };
    require('node:vm').runInNewContext(source, {$, window:{confirm:()=>true}, clearTimeout(){}, setInterval(){}, clearInterval(){}, setTimeout:fn=>fn()});
    handlers['#rw-addcatclick']();
    assert.equal(jobs.length,0);
    handlers['#rw-runclick']();
    assert.equal(new Set(jobs.map(j=>j.batch_id)).size,1);
    assert.ok(jobs.every(j=>j.count>0 && j.count<=5));
    for(let id=1;id<=size;id++) {
      const part=jobs.filter(j=>j.product_id===id);
      assert.equal(part.reduce((n,j)=>n+j.count,0), each ? total : Math.floor(total/size)+(id<=total%size?1:0));
      assert.ok(part.slice(1).every(j=>j.source==='src'+id));
    }
  }
}
console.log('PASS 253 manual queue distributions');
