<?php

namespace App\Controller;

use App\Service\JsonCrawlStorage;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class GraphController
{
    #[Route('/api/graph', name: 'api_graph', methods: ['GET'])]
    public function data(JsonCrawlStorage $storage): JsonResponse
    {
        $records = $storage->all();
        $nodes = [];
        $edges = [];
        $known = [];

        foreach ($records as $record) {
            if (!is_array($record) || !is_string($record['id'] ?? null) || !is_string($record['target'] ?? null)) {
                continue;
            }
            $known[$record['id']] = true;
            $nodes[$record['id']] = ['id' => $record['id'], 'label' => $record['target'], 'crawled' => true];
        }

        foreach ($records as $record) {
            if (!is_array($record) || !is_string($record['id'] ?? null)) {
                continue;
            }
            foreach (($record['references'] ?? []) as $reference) {
                if (!is_array($reference) || !is_string($reference['target'] ?? null)) {
                    continue;
                }
                $targetId = $reference['targetId'] ?? null;
                if (!is_string($targetId) || !isset($known[$targetId])) {
                    $targetId = 'domain:'.$reference['target'];
                    $nodes[$targetId] ??= ['id' => $targetId, 'label' => $reference['target'], 'crawled' => false];
                }
                $edges[$record['id'].'>'.$targetId] = ['source' => $record['id'], 'target' => $targetId];
            }
        }

        return new JsonResponse(['nodes' => array_values($nodes), 'edges' => array_values($edges)]);
    }

    #[Route('/graph', name: 'graph_view', methods: ['GET'])]
    public function page(): Response
    {
        $html = <<<'HTML'
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Crawl connection graph</title>
<style>
:root{color-scheme:dark;--bg:#0b1020;--panel:#111a2e;--line:#253451;--text:#e8eefb;--muted:#91a1bd;--accent:#77b7ff}*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--text);font:14px/1.5 system-ui,sans-serif}.shell{max-width:1440px;margin:auto;padding:28px}.top{display:flex;align-items:end;justify-content:space-between;gap:20px;margin-bottom:18px}h1{font-size:26px;margin:0 0 4px}p{margin:0;color:var(--muted)}.controls{display:flex;align-items:center;gap:14px;flex-wrap:wrap}.check{color:var(--muted)}button{border:1px solid var(--line);border-radius:8px;background:var(--panel);color:var(--text);padding:8px 12px;cursor:pointer}button:hover{border-color:var(--accent)}.stats{color:var(--muted);font-variant-numeric:tabular-nums}.stage{height:min(75vh,820px);min-height:440px;position:relative;background:radial-gradient(ellipse at center,#121d34,#0d1426 72%);border:1px solid var(--line);border-radius:14px;overflow:hidden}svg{width:100%;height:100%;touch-action:none}.edge{stroke:#536581;stroke-opacity:.3;stroke-width:1}.edge.internal{stroke:#80baff;stroke-opacity:.42}.edge.highlight{stroke:#ffd166;stroke-opacity:1;stroke-width:2.4}.node{cursor:pointer}.node circle{stroke-width:1.5}.node.crawled circle{fill:#4f9dff;stroke:#b7d9ff}.node.unresolved circle{fill:#18243a;stroke:#6f819f}.node:hover circle,.node.selected circle{stroke:#ffd166;stroke-width:3}.node.dimmed{opacity:.18}.node text{fill:#dce7f8;font-size:11px;paint-order:stroke;stroke:#0b1020;stroke-width:3px;stroke-linejoin:round;pointer-events:none}.node.unresolved text{display:none}.node:hover text,.node.selected text{display:block}.tip{position:absolute;display:none;pointer-events:none;background:#17233a;border:1px solid #354969;border-radius:8px;padding:8px 10px;box-shadow:0 8px 30px #0008;max-width:320px}.tip strong{display:block}.tip span{color:var(--muted);font-size:12px}.legend{position:absolute;left:14px;bottom:12px;color:var(--muted);font-size:12px;background:#0b1020cc;padding:5px 8px;border-radius:6px}.dot{display:inline-block;width:9px;height:9px;border-radius:50%;margin:0 5px 0 8px}.dot:first-child{margin-left:0}.error{padding:24px;color:#ffb4b4}
</style></head><body><main class="shell"><div class="top"><div><h1>Crawl connection graph</h1><p>Each arrow follows a link discovered on a crawled homepage.</p></div><div class="controls"><label class="check"><input id="only" type="checkbox"> Crawled domains only</label><span id="stats" class="stats">Loading…</span><button id="reset">Reset view</button></div></div><div class="stage" id="stage"><svg id="graph" role="img" aria-label="Graph of crawled domains and their references"><g id="world"></g></svg><div id="tip" class="tip"></div><div class="legend"><i class="dot" style="background:#4f9dff"></i>Crawled <i class="dot" style="background:#18243a;border:1px solid #6f819f"></i>Referenced, not crawled</div></div></main>
<script>
const svg=document.querySelector('#graph'),world=document.querySelector('#world'),stage=document.querySelector('#stage'),tip=document.querySelector('#tip');let data,zoom={x:0,y:0,k:1},drag=null,selected=null;
function render(){const only=document.querySelector('#only').checked,nodes=data.nodes.filter(n=>!only||n.crawled),ids=new Set(nodes.map(n=>n.id)),edges=data.edges.filter(e=>ids.has(e.source)&&ids.has(e.target));const w=stage.clientWidth,h=stage.clientHeight,cx=w/2,cy=h/2,positions=new Map();nodes.forEach((n,i)=>{const a=i*2.399963,r=35+Math.sqrt(i+1)*Math.min(w,h)*.039;positions.set(n.id,{x:cx+Math.cos(a)*r,y:cy+Math.sin(a)*r})});world.innerHTML='';const byId=new Map(nodes.map(n=>[n.id,n])),highlighted=new Set(selected?[selected]:[]);if(selected)edges.filter(e=>e.source===selected).forEach(e=>highlighted.add(e.target));edges.forEach(e=>{const a=positions.get(e.source),b=positions.get(e.target),line=document.createElementNS('http://www.w3.org/2000/svg','line');line.setAttribute('x1',a.x);line.setAttribute('y1',a.y);line.setAttribute('x2',b.x);line.setAttribute('y2',b.y);line.setAttribute('class','edge '+(byId.get(e.target)?.crawled?'internal':'')+(selected&&e.source===selected?' highlight':''));world.append(line)});nodes.forEach(n=>{const p=positions.get(n.id),g=document.createElementNS('http://www.w3.org/2000/svg','g');g.setAttribute('class','node '+(n.crawled?'crawled':'unresolved')+(selected===n.id?' selected':'')+(selected&&!highlighted.has(n.id)?' dimmed':''));g.setAttribute('transform',`translate(${p.x},${p.y})`);const c=document.createElementNS('http://www.w3.org/2000/svg','circle');c.setAttribute('r',n.crawled?6:4);g.append(c);const t=document.createElementNS('http://www.w3.org/2000/svg','text');t.setAttribute('x',9);t.setAttribute('y',4);t.textContent=n.label;g.append(t);g.addEventListener('click',e=>{e.stopPropagation();selected=selected===n.id?null:n.id;render()});g.addEventListener('pointerenter',ev=>{tip.innerHTML=`<strong>${escapeHtml(n.label)}</strong><span>${n.crawled?'Crawled domain':'Referenced domain (not crawled)'} · ${edges.filter(x=>x.source===n.id).length} references</span>`;tip.style.display='block';moveTip(ev)});g.addEventListener('pointermove',moveTip);g.addEventListener('pointerleave',()=>tip.style.display='none');world.append(g)});applyZoom();document.querySelector('#stats').textContent=`${nodes.length} domains · ${edges.length} connections`}
function escapeHtml(s){return s.replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]))}function moveTip(e){const r=stage.getBoundingClientRect();tip.style.left=(e.clientX-r.left+12)+'px';tip.style.top=(e.clientY-r.top+12)+'px'}function applyZoom(){world.setAttribute('transform',`translate(${zoom.x} ${zoom.y}) scale(${zoom.k})`)}
svg.addEventListener('click',e=>{if(e.target===svg||e.target===world){selected=null;render()}});svg.addEventListener('wheel',e=>{e.preventDefault();const r=svg.getBoundingClientRect(),x=e.clientX-r.left,y=e.clientY-r.top,k=Math.max(.2,Math.min(4,zoom.k*(e.deltaY<0?1.12:.89)));zoom.x=x-(x-zoom.x)*k/zoom.k;zoom.y=y-(y-zoom.y)*k/zoom.k;zoom.k=k;applyZoom()},{passive:false});svg.addEventListener('pointerdown',e=>{drag={x:e.clientX-zoom.x,y:e.clientY-zoom.y};svg.setPointerCapture(e.pointerId)});svg.addEventListener('pointermove',e=>{if(drag){zoom.x=e.clientX-drag.x;zoom.y=e.clientY-drag.y;applyZoom()}});svg.addEventListener('pointerup',()=>drag=null);document.querySelector('#only').addEventListener('change',()=>{if(document.querySelector('#only').checked&&!data.nodes.find(n=>n.id===selected)?.crawled)selected=null;render()});document.querySelector('#reset').addEventListener('click',()=>{zoom={x:0,y:0,k:1};selected=null;render()});new ResizeObserver(()=>{if(data)render()}).observe(stage);
fetch('/api/graph').then(r=>{if(!r.ok)throw Error('Could not load crawl data');return r.json()}).then(d=>{data=d;render()}).catch(e=>{stage.innerHTML=`<div class="error">${escapeHtml(e.message)}</div>`});
</script></body></html>
HTML;

        return new Response($html, headers: ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
