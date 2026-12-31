import { canConnect } from "./workflow-graph.mjs";
const form=document.querySelector('[data-workflow-form]');
if(form){
    const $=sel=>form.querySelector(sel), canvas=$('[data-wf-canvas]'), nodes=$('[data-wf-nodes]'), lines=$('[data-wf-lines]'), json=$('[data-wf-json]'), from=$('[data-wf-from]'), to=$('[data-wf-to]'), source=$('[data-wf-source]'), status=$('[data-wf-status]');
    let graph={nodes:[],edges:[]};
    const svgNS='http://www.w3.org/2000/svg';
    const say=s=>status.textContent=s;
    const label=n=>Array.from(source.options).find(o=>o.value===n.type+':'+n.ref)?.textContent??n.type+' #'+n.ref;
    const write=()=>{json.value=JSON.stringify(graph);};
    const locate=(id)=>graph.nodes.find(n=>n.id===id);
    function drawLines(){
        lines.replaceChildren();
        for(const edge of graph.edges){
            const a=locate(edge.from),b=locate(edge.to);
            if(!a||!b)continue;
            const line=document.createElementNS(svgNS,'line');
            line.setAttribute('x1',a.x+90);line.setAttribute('y1',a.y+27);line.setAttribute('x2',b.x+90);line.setAttribute('y2',b.y+27);line.setAttribute('stroke','#7b83eb');line.setAttribute('stroke-width','3');
            lines.append(line);
            const dx=b.x-a.x,dy=b.y-a.y,angle=Math.atan2(dy,dx),mx=a.x+90+dx*.65,my=a.y+27+dy*.65;
            const arrow=document.createElementNS(svgNS,'polygon');
            arrow.setAttribute('points',[[mx,my],[mx-12*Math.cos(angle-.5),my-12*Math.sin(angle-.5)],[mx-12*Math.cos(angle+.5),my-12*Math.sin(angle+.5)]].map(p=>p.join(',')).join(' '));arrow.setAttribute('fill','#7b83eb');lines.append(arrow);
        }
    }
    function render(){
        nodes.replaceChildren();from.replaceChildren();to.replaceChildren();$('[data-wf-edges]').replaceChildren();
        for(const n of graph.nodes){
            for(const select of [from,to]){const option=document.createElement('option');option.value=n.id;option.textContent=n.id+' · '+label(n);select.append(option);}
            const box=document.createElement('div');box.className='wf-node';box.style.left=n.x+'px';box.style.top=n.y+'px';
            const grip=document.createElement('button');grip.type='button';grip.className='wf-grip';grip.textContent=n.id+' · '+label(n);grip.setAttribute('aria-label','Move '+n.id);
            const remove=document.createElement('button');remove.type='button';remove.textContent='×';remove.setAttribute('aria-label','Remove '+n.id);
            remove.addEventListener('click',()=>{graph.nodes=graph.nodes.filter(v=>v.id!==n.id);graph.edges=graph.edges.filter(e=>e.from!==n.id&&e.to!==n.id);render();});
            function move(x,y){n.x=Math.round(Math.max(0,Math.min(760,x)));n.y=Math.round(Math.max(0,Math.min(540,y)));box.style.left=n.x+'px';box.style.top=n.y+'px';write();drawLines();}
            grip.addEventListener('keydown',e=>{const deltas={ArrowLeft:[-10,0],ArrowRight:[10,0],ArrowUp:[0,-10],ArrowDown:[0,10]};if(deltas[e.key]){e.preventDefault();move(n.x+deltas[e.key][0],n.y+deltas[e.key][1]);}});
            grip.addEventListener('pointerdown',e=>{if(e.button!==0)return;grip.setPointerCapture(e.pointerId);const sx=e.clientX,sy=e.clientY,x=n.x,y=n.y;const drag=event=>move(x+event.clientX-sx,y+event.clientY-sy);grip.addEventListener('pointermove',drag);grip.addEventListener('lostpointercapture',()=>grip.removeEventListener('pointermove',drag),{once:true});});
            box.append(grip,remove);nodes.append(box);
        }
        for(const e of graph.edges){const b=document.createElement('button');b.type='button';b.textContent=e.from+' → '+e.to+' ×';b.className='button';b.onclick=()=>{graph.edges=graph.edges.filter(x=>x!==e);render();};$('[data-wf-edges]').append(b);}
        drawLines();write();say(graph.nodes.length+' nodes · '+graph.edges.length+' edges');
    }
    function load(){
        try{
            const next=JSON.parse(json.value);
            if(!Array.isArray(next.nodes)||next.nodes.length>8||!Array.isArray(next.edges)||next.edges.length>28||next.nodes.some(n=>!n||typeof n.id!=='string'||!['agent','skill'].includes(n.type)||!Number.isInteger(n.ref)||!Number.isInteger(n.x)||!Number.isInteger(n.y))||next.edges.some(e=>!e||typeof e.from!=='string'||typeof e.to!=='string'))throw Error();
            graph=next;render();
        }catch{say('Invalid JSON for canvas; edit or reload. Server also validates graph.');}
    }
    $('[data-wf-add]').onclick=()=>{if(!source.value||graph.nodes.length>=8){say('Choose a source; max 8 nodes.');return;}const [type,ref]=source.value.split(':');let i=1;while(locate('n'+i))i++;graph.nodes.push({id:'n'+i,type,ref:Number(ref),x:40+((graph.nodes.length%4)*205),y:60+Math.floor(graph.nodes.length/4)*130});render();};
    $('[data-wf-connect]').onclick=()=>{const a=from.value,b=to.value;if(!canConnect(graph,a,b)){say('Choose distinct nodes; duplicate edges and cycles are not allowed.');return;}graph.edges.push({from:a,to:b});render();};
    $('[data-wf-load]').onclick=load;load();
}
