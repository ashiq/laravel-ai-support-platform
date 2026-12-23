<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}"><title>Folio · Support inbox</title><link rel="stylesheet" href="/folio.css"></head>
<body><header><strong><i></i>Folio</strong><span>Support workspace</span><small id="mode"></small><button id="exit">Sign out</button></header>
<div id="notice" role="alert" hidden></div>
<main hidden><aside><div class="row"><h2>Inbox</h2><button class="primary" id="new">＋ Ticket</button></div>
<input id="search" placeholder="Search tickets" aria-label="Search tickets" type="search">
<nav><button data-tab="all" class="active">All</button><button data-tab="review">Review</button><button data-tab="escalated">Handoffs</button></nav>
<div id="list"></div></aside>
<section id="detail"></section>
<aside id="library"><div class="row"><h2>Knowledge</h2><button id="add">＋ Article</button></div><p>Expand a passage to verify a draft.</p><div id="sources"></div></aside></main>
<dialog><form id="entry"></form></dialog>
<script src="/folio.js"></script></body></html>
