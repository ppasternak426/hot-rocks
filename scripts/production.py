"""Prepare and check the Astro output before granting the upload step credentials."""
from html.parser import HTMLParser
import re
from pathlib import Path
from urllib.parse import urljoin, urlsplit, unquote
from xml.sax.saxutils import escape

ROOT = "https://thehotrockssauna.co.uk"
API = "https://schedule.thehotrockssauna.co.uk/hot-rocks-booking.php"
REDIRECTS = {
    "/home/": "/",
    "/about-us/": "/sessions/",
    "/booking-demo/": "/book/",
    "/elementor-139/": "/terms/",
    "/service/saturday-slow-sauna-2-hour/": "/sessions/slow-sauna/",
    "/service/whisking-it-up-a-traditional-sauna-experience/": "/sessions/whisking-it-up/",
    "/service/saunasteak-for-two/": "/sessions/sauna-and-steak-for-two/",
    "/service/saunasteak-for-two-77a/": "/sessions/sauna-and-steak-for-two/",
    "/service-category/saunasteak-for-two-2/": "/sessions/sauna-and-steak-for-two/",
    "/service-category/private/": "/sessions/#private-sessions",
    "/service/private-session/": "/sessions/#private-sessions",
    "/service/journey-by-steam-with-nick/": "/events/",
    "/service/octoberfest-special/": "/events/",
    "/service/samhain-sweathouse-retreat/": "/events/",
    "/service/sauna-master-guided-session-2-5hours/": "/sessions/#guided-sessions",
    "/service/traditional-1-to-1-experience-with-andrea-2hours/": "/sessions/#guided-sessions",
    "/service/lgbtq/": "/sessions/",
    "/service/woman-only-communal-session/": "/sessions/",
}


class Page(HTMLParser):
    def __init__(self, path):
        super().__init__()
        self.ids, self.links, self.canonicals = set(), [], []
        self.noindex = False
        self.html = path.read_text()
        self.feed(self.html)
        self.close()

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if a.get("id"):
            self.ids.add(a["id"])
        if tag == "a" and a.get("href"):
            self.links.append(a["href"])
        if tag == "link" and a.get("rel") == "canonical":
            self.canonicals.append(a.get("href"))
        if tag == "meta" and a.get("name") == "robots":
            self.noindex |= "noindex" in a.get("content", "").lower()


def require(ok, message):
    if not ok:
        raise ValueError(message)


def prepare(root):
    pages = {"/" + p.relative_to(root).as_posix()[:-10]: Page(p)
             for p in root.rglob("index.html")}
    for path in REDIRECTS:
        pages.pop(path, None)
    for path in "/ /sessions/ /book/ /gallery/ /terms/ /privacy/ /first-visit/ /visit/ /gift-vouchers/ /events/ /about/ /benefits/".split():
        require(path in pages, "Missing " + path)
    require(Page(root / "404.html").noindex, "404 must be noindex")
    require(API in pages["/book/"].html and "This preview uses test bookings" not in pages["/book/"].html, "Booking configuration")
    require({"book", "about", "contact", "benefits"} <= pages["/"].ids and "faq" in pages["/first-visit/"].ids, "Legacy anchors")
    for route, page in pages.items():
        require(page.canonicals == [ROOT + route] and not page.noindex, "SEO " + route)
        require("preview.thehotrockssauna.co.uk" not in page.html, "Preview reference " + route)
        for href in page.links:
            u = urlsplit(urljoin(ROOT + route, href))
            if u.hostname != "thehotrockssauna.co.uk":
                continue
            path = unquote(u.path)
            target = path.rstrip("/") + "/"
            target = urlsplit(REDIRECTS.get(target, target)).path
            if target not in pages:
                require(".." not in path.split("/") and (root / path.lstrip("/")).is_file(), "Broken link " + route + " " + href)
            elif u.fragment and not (target == "/" and u.fragment in ("health", "faq", "content")):
                require(unquote(u.fragment) in pages[target].ids, "Broken fragment " + route + " " + href)
    urls = "".join("<url><loc>" + escape(ROOT + path) + "</loc></url>\n" for path in sorted(pages))
    (root / "sitemap.xml").write_text('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n' + urls + '</urlset>\n')
    (root / "robots.txt").write_text("User-agent: *\nAllow: /\nSitemap: " + ROOT + "/sitemap.xml\n")
    rules = ["DirectoryIndex index.html", "ErrorDocument 404 /404.html", "RewriteEngine On",
             r"RewriteCond %{HTTP_HOST} ^www\.thehotrockssauna\.co\.uk$ [NC]",
             "RewriteRule ^ https://thehotrockssauna.co.uk%{REQUEST_URI} [R=301,L,NE]"]
    for path, target in REDIRECTS.items():
        u = urlsplit(target)
        require(u.path in pages and (not u.fragment or u.fragment in pages[u.path].ids), "Bad redirect " + path)
        # Apache otherwise appends the original query after the fragment.
        if u.fragment:
            rules.extend(["RewriteCond %{REQUEST_METHOD} ^(GET|HEAD)$",
                          "RewriteCond %{QUERY_STRING} !^$",
                          "RewriteRule ^" + re.escape(path.strip("/")) + "/?$ " + u.path
                          + "?%{QUERY_STRING}#" + u.fragment + " [R=301,L,NE]"])
        rules.append("RewriteCond %{REQUEST_METHOD} ^(GET|HEAD)$")
        rules.append("RewriteRule ^" + re.escape(path.strip("/")) + "/?$ " + target + " [R=301,L,NE]")
    (root / ".htaccess").write_text("\n".join(rules) + "\n")
    print("Validated", len(pages), "canonical pages")


if __name__ == "__main__":
    prepare(Path("dist"))
