"use strict";
const $ = (s) => document.querySelector(s),
    esc = (x) =>
        String(x ?? "").replace(
            /[&<>"']/g,
            (c) => "&#" + c.charCodeAt(0) + ";",
        );
const preview = window.demo;
let tickets = [],
    articles = [],
    current,
    tab = "all",
    stream,
    timer;
const statusLabel = {
    drafting: "Drafting",
    review: "Review",
    open: "Open",
    escalated: "Handoff",
    approved: "Approved",
    failed: "Failed",
};
const pill = (t) =>
    '<span class="pill ' + t.status + '">' + statusLabel[t.status] + "</span>";
async function api(path, body, method = body ? "POST" : "GET") {
    const res = await fetch(path, {
        method,
        headers: {
            Accept: "application/json",
            "Content-Type": "application/json",
            "X-CSRF-TOKEN": $("meta[name=csrf-token]").content,
        },
        body: JSON.stringify(body),
    });
    if (res.status === 204) return;
    const out = await res.json();
    if (!res.ok)
        throw new Error(
            res.status === 409
                ? "Ticket changed. Reload to see its latest state."
                : out.message || "Request failed",
        );
    return out;
}
function notify(message) {
    let n = $("#notice");
    n.textContent = message;
    n.hidden = false;
    clearTimeout(timer);
    timer = setTimeout(() => (n.hidden = true), 4800);
}
function list() {
    let q = $("#search").value.toLowerCase();
    $("#list").innerHTML =
        tickets
            .filter(
                (t) =>
                    (tab === "all" || t.status === tab) &&
                    [t.subject, t.customer, t.question]
                        .join(" ")
                        .toLowerCase()
                        .includes(q),
            )
            .map(
                (t) =>
                    '<button data-id="' +
                    t.id +
                    '" class="' +
                    (current === t ? "selected" : "") +
                    '"><span class="row">' +
                    esc(t.customer) +
                    pill(t) +
                    "</span><b>" +
                    esc(t.subject) +
                    "</b><small>" +
                    esc(t.question) +
                    "</small></button>",
            )
            .join("") || "<p>No tickets match this filter.</p>";
}
function show(t) {
    stream?.close();
    current = t;
    list();
    const refs = JSON.parse(t?.sources || "[]");
    const passage = (a, i) =>
        "<details " +
        (i >= 0 ? 'class="match" open' : "") +
        "><summary>" +
        (i >= 0 ? "[" + (i + 1) + "] " : "") +
        esc(a.title) +
        "</summary><p>" +
        esc(a.excerpt || a.body) +
        "</p></details>";
    $("#sources").innerHTML =
        (refs.length
            ? '<span class="label">Retrieved passages</span>' +
              refs.map(passage).join("")
            : "") +
        '<span class="label">All articles · ' +
        articles.length +
        "</span>" +
        articles.map((a) => passage(a, -1)).join("");
    if (!t) {
        $("#detail").textContent = "Create a ticket to begin.";
        return;
    }
    const done = t.status === "approved",
        review = t.status === "review",
        busy = t.status === "drafting";
    let prompt = {
        open: "Search the knowledge base and prepare a reply for review.",
        failed: "Drafting failed. Check the worker and model connection, then retry.",
        escalated:
            "A person needs to review this request. Add a relevant article before retrying.",
        drafting: "Retrieving relevant passages…",
    };
    $("#detail").innerHTML =
        '<div class="row"><span class="label">Ticket / ' +
        String(t.id).padStart(4, "0") +
        "</span>" +
        pill(t) +
        "</div><h1>" +
        esc(t.subject) +
        '</h1><div class="card"><div class="person"><span class="avatar">' +
        esc(
            t.customer
                .split(/\s+/)
                .slice(0, 2)
                .map((x) => x[0])
                .join("")
                .toUpperCase(),
        ) +
        "</span><div><b>" +
        esc(t.customer) +
        "</b><br><small>Customer message</small></div></div><p>" +
        esc(t.question) +
        '</p></div><div class="card draft"><div class="row"><b>✦ ' +
        (done ? "Approved reply" : "Reply assistant") +
        "</b><small>" +
        refs.length +
        " source" +
        (refs.length === 1 ? "" : "s") +
        "</small></div>" +
        (review
            ? '<textarea id="reply" maxlength="6000" aria-label="Edit draft">' +
              esc(t.draft) +
              "</textarea>"
            : "<p>" + esc(t.draft || prompt[t.status]) + "</p>") +
        "<small>" +
        (done
            ? "Saved to the decision log. No email was sent."
            : "Verify each claim against the sources. Nothing is sent automatically.") +
        '</small><div class="actions">' +
        (done
            ? ""
            : (t.status === "escalated"
                  ? ""
                  : '<button data-act="escalate">Hand off</button>') +
              (busy
                  ? ""
                  : '<button data-act="draft" class="' +
                    (review ? "" : "primary") +
                    '">' +
                    (review ? "Regenerate" : "Draft reply") +
                    "</button>") +
              (review
                  ? '<button class="primary" data-act="approve">Approve reply</button>'
                  : "")) +
        "</div></div>";
    if (busy && !preview) {
        stream = new EventSource("/tickets/" + t.id + "/events");
        stream.onmessage = (e) => {
            const row = JSON.parse(e.data);
            if (!row || current !== t) {
                stream.close();
                return;
            }
            Object.assign(t, row);
            if (t.status !== "drafting") show(t);
            else if (t.draft) $(".draft p").textContent = t.draft;
        };
    }
}
function select(t) {
    tab = "all";
    $("#search").value = "";
    $("nav .active").classList.remove("active");
    $("[data-tab=all]").classList.add("active");
    show(t);
}
async function refresh(id) {
    const data = preview || (await api("/inbox"));
    tickets = data.tickets;
    articles = data.articles;
    $("#mode").textContent = preview
        ? "Offline preview"
        : data.driver === "ollama"
          ? "Ollama · AI"
          : "Extractive mode";
    $("main").hidden = false;
    select(tickets.find((t) => t.id === id) || tickets[0]);
}
function simulate(t) {
    const terms = (s) =>
        new Set(
            s
                .toLowerCase()
                .match(/[a-z0-9]{3,}/g)
                ?.filter(
                    (x) =>
                        !"and the that with can how our you this from have what where will for are get under was who after within only your"
                            .split(" ")
                            .includes(x),
                ),
        );
    let q = [...terms(t.subject + " " + t.question)];
    const ranked = articles
        .map((a) => ({
            title: a.title,
            excerpt: a.body,
            score: q.reduce(
                (v, x) => v + 2 * terms(a.title).has(x) + terms(a.body).has(x),
                0,
            ),
        }))
        .sort((a, b) => b.score - a.score);
    const hits = ranked
        .filter((a) => a.score >= 3 && a.score >= ranked[0].score * 0.75)
        .slice(0, 2);
    Object.assign(t, {
        status: hits.length ? "review" : "escalated",
        sources: JSON.stringify(hits),
        draft: hits.map((a, i) => a.excerpt + " [" + (i + 1) + "]").join("\n"),
    });
}
$("#detail").onclick = async (e) => {
    let act = e.target.dataset.act;
    if (!act) return;
    let t = current,
        reply = $("#reply")?.value.trim();
    if (act === "approve" && !reply) return notify("Write a reply first.");
    e.target.disabled = true;
    try {
        if (preview) {
            if (act === "draft") simulate(t);
            else
                Object.assign(t, {
                    status: act === "approve" ? "approved" : "escalated",
                    draft: act === "approve" ? reply : "",
                });
            show(t);
        } else {
            await api("/tickets/" + t.id + "/" + act, {
                revision: t.revision,
                reply,
            });
            await refresh(t.id);
        }
    } catch (err) {
        notify(err.message);
    } finally {
        e.target.disabled = false;
    }
};
$("#search").oninput = list;
$("nav").onclick = (e) => {
    if (e.target.dataset.tab) {
        $("nav .active").classList.remove("active");
        e.target.classList.add("active");
        tab = e.target.dataset.tab;
        list();
    }
};
$("#list").onclick = (e) => {
    let id = e.target.closest("button")?.dataset.id;
    if (id) show(tickets.find((t) => t.id == id));
};
function form(kind) {
    const login = kind === "session",
        ticket = kind === "tickets",
        dialog = $("dialog"),
        f = $("#entry");
    const fields = login
        ? ["email", "password"]
        : ticket
          ? ["customer", "subject", "question"]
          : ["title", "body"];
    f.innerHTML =
        "<h2>" +
        (login
            ? "Sign in to Folio"
            : ticket
              ? "New ticket"
              : "Add knowledge article") +
        "</h2>" +
        fields
            .map(
                (k) =>
                    "<label>" +
                    k[0].toUpperCase() +
                    k.slice(1) +
                    (["question", "body"].includes(k)
                        ? '<textarea required rows="5" name="' +
                          k +
                          '"></textarea>'
                        : '<input required name="' +
                          k +
                          '" type="' +
                          (login ? k : "text") +
                          '" ' +
                          (k === "email" ? 'value="agent@example.test"' : "") +
                          ">") +
                    "</label>",
            )
            .join("") +
        '<p role="alert"></p><div class="row">' +
        (login ? "" : '<button type="button" id="cancel">Cancel</button>') +
        '<button class="primary">' +
        (login ? "Sign in" : "Save") +
        "</button></div>";
    dialog.oncancel = (e) => {
        if (login) e.preventDefault();
    };
    if (!login) $("#cancel").onclick = () => dialog.close();
    f.onsubmit = async (e) => {
        e.preventDefault();
        let data = Object.fromEntries(new FormData(f)),
            id = current?.id;
        try {
            if (preview) {
                if (ticket) {
                    id = Math.max(0, ...tickets.map((t) => t.id)) + 1;
                    tickets.unshift({ ...data, id, status: "open" });
                } else articles.push(data);
            } else {
                const r = await api("/" + kind, data);
                if (login) return location.reload();
                if (ticket) id = r.id;
            }
            dialog.close();
            await refresh(id);
        } catch (err) {
            $("form p").textContent = err.message;
        }
    };
    dialog.showModal();
}
$("#new").onclick = () => form("tickets");
$("#add").onclick = () => form("articles");
$("#exit").textContent = preview ? "Reset" : "Sign out";
$("#exit").onclick = async () => {
    if (!preview) await api("/session", undefined, "DELETE");
    location.reload();
};
if (preview) {
    preview.tickets.forEach((t, i) =>
        Object.assign(t, { id: i + 1, status: "open" }),
    );
    articles = preview.articles;
    simulate(preview.tickets[0]);
    simulate(preview.tickets[3]);
}
refresh().catch(() => form("session"));
