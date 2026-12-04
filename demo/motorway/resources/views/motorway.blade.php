<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}"><title>Motorway control · King</title><link rel="icon" href="/icon.png"><link rel="stylesheet" href="/road.css"><script type="module" src="/map.js"></script></head>
<body><header><strong><i>Ⅲ</i> King <span>/</span> Traffic</strong><a href="{{ $control ? '/' : '/control' }}" target="_blank" rel="noopener">{{ $control ? 'Open spectator view' : 'Operator sign-in' }} ↗</a></header>
<main><div class="title"><div><p class="kicker">Traffic operations / Eastbound</p><h1>Motorway control<span>.</span></h1></div><span class="live" id="status" role="status">Connecting</span></div>
<div class="layout"><aside>
@if ($control)
<section><h2>Traffic controls</h2><form id="controls">
<label for="target">Vehicle count</label><div class="stepper"><button type="button" class="secondary" id="fewer" aria-label="Remove 25 vehicles">−25</button><input id="target" name="target" type="number" min="1" max="900" step="1" required><button type="button" class="secondary" id="more" aria-label="Add 25 vehicles">+25</button></div>
<button type="button" id="setCount">Set vehicle count</button><small id="volumeMode"></small>
<label for="density">Target density <output id="densityOut"></output></label><input id="density" name="density" type="range" min="2" max="75"><small>Vehicles per km per lane</small>
<label for="speed">Desired speed <output id="speedOut"></output></label><input id="speed" type="range" min="30" max="140" step="5">
<label for="rate">Simulation speed</label><select id="rate"><option value="1">Real time</option><option value="4">4×</option><option value="8">8×</option><option value="16">16×</option><option value="32">32×</option></select>
<fieldset id="lanes"><legend>Lane closure · km 3.4</legend><div><button type="button" data-lane="-1">All open</button><button type="button" data-lane="0">Left</button><button type="button" data-lane="1">Middle</button><button type="button" data-lane="2">Right</button></div></fieldset><label class="toggle"><input id="sensors" type="checkbox">Detectors online</label>
<button type="submit">Apply settings</button><button type="button" class="secondary" id="rush">Run rush hour ↗</button><small id="feedback" role="status"></small>
</form></section>
@endif
<section><h2>Exit 14</h2><strong id="diversion">—</strong><p id="reason">Waiting for detector readings.</p><div class="pair"><span>Diverted vehicles</span><b id="diverted">—</b></div></section>
<section><h2>Detector readings</h2><div class="tabs" aria-label="Select detector">
<button data-post="0">A</button><button data-post="1">B</button><button data-post="2">C</button></div><p id="sensorTitle"></p>
<div class="pair"><span>Mean speed</span><b id="mean">—</b></div><div class="pair"><span>Flow</span><b id="flow">—</b></div><div class="pair"><span>Occupancy</span><b id="occ">—</b></div></section>
</aside><article><section class="atlas"><div class="panel-head"><h2>Corridor map</h2><span>0.0 — 4.0 km &nbsp; →</span></div><canvas id="map" aria-label="Eastbound traffic, detectors A through C, Exit 14 and the downstream lane closure"></canvas><div class="map-foot"><span><i></i> Moving &nbsp; <i class="slow"></i> Slow &nbsp; <i class="route"></i> Diverting</span><button id="pause" class="secondary">Pause view</button></div></section>
<section class="metrics"><div><small>Vehicles on map</small><strong id="active">—</strong><small id="fleetTarget"></small></div><div><small>Measured density</small><strong id="densityValue">—</strong></div><div><small>Queue length</small><strong id="queue">—</strong></div><div><small>Simulation time</small><strong id="clock">—</strong><small id="pace"></small></div></section>
<section class="below"><h2>Roadside signs</h2><div class="signs"><div><small>Gantry 01 · before Exit 14</small><b id="sign1">—</b></div><div><small>Gantry 02 · before roadworks</small><b id="sign2">—</b></div></div></section></article></div>
<footer><span>KING / IIBIN</span><span id="wire">Awaiting stream</span></footer></main></body></html>
