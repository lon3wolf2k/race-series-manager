/* Race Series Manager: interactive GPX route map and elevation profile. */
(function () {
    'use strict';

    var i18n = window.rsmGpxMap || {};

    function toRad(deg) {
        return deg * Math.PI / 180;
    }

    function haversine(a, b) {
        var R = 6371000;
        var dLat = toRad(b.lat - a.lat);
        var dLon = toRad(b.lon - a.lon);
        var h = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
            Math.cos(toRad(a.lat)) * Math.cos(toRad(b.lat)) * Math.sin(dLon / 2) * Math.sin(dLon / 2);
        return 2 * R * Math.asin(Math.min(1, Math.sqrt(h)));
    }

    function parseGpx(text) {
        var doc = new DOMParser().parseFromString(text, 'application/xml');
        if (doc.getElementsByTagName('parsererror').length) {
            return [];
        }

        var nodes = doc.getElementsByTagName('trkpt');
        if (!nodes.length) {
            nodes = doc.getElementsByTagName('rtept');
        }

        var points = [];
        var dist = 0;
        for (var i = 0; i < nodes.length; i++) {
            var lat = parseFloat(nodes[i].getAttribute('lat'));
            var lon = parseFloat(nodes[i].getAttribute('lon'));
            if (isNaN(lat) || isNaN(lon)) {
                continue;
            }
            var eleNode = nodes[i].getElementsByTagName('ele')[0];
            var ele = eleNode ? parseFloat(eleNode.textContent) : NaN;
            var point = { lat: lat, lon: lon, ele: isNaN(ele) ? null : ele, dist: 0 };
            if (points.length) {
                dist += haversine(points[points.length - 1], point);
            }
            point.dist = dist;
            points.push(point);
        }
        return points;
    }

    function ascent(points) {
        // Ignore small bumps (GPS noise) by only counting climbs once they
        // exceed a 5 m threshold from the last low point.
        var total = 0;
        var ref = null;
        for (var i = 0; i < points.length; i++) {
            var e = points[i].ele;
            if (e === null) {
                continue;
            }
            if (ref === null) {
                ref = e;
                continue;
            }
            if (e - ref >= 5) {
                total += e - ref;
                ref = e;
            } else if (e < ref) {
                ref = e;
            }
        }
        return Math.round(total);
    }

    function formatKm(m) {
        return (m / 1000).toFixed(1).replace('.', ',') + ' km';
    }

    function svgEl(name, attrs) {
        var el = document.createElementNS('http://www.w3.org/2000/svg', name);
        for (var k in attrs) {
            if (Object.prototype.hasOwnProperty.call(attrs, k)) {
                el.setAttribute(k, attrs[k]);
            }
        }
        return el;
    }

    // Aid stations ({name, km}) placed on the track: adds the matching point.
    function placeStations(stations, points) {
        var total = points[points.length - 1].dist;
        var placed = [];
        (stations || []).forEach(function (s) {
            var d = s.km * 1000;
            if (!(d > 0) || d > total * 1.02) {
                return;
            }
            d = Math.min(d, total);
            var lo = 0, hi = points.length - 1;
            while (lo < hi) {
                var mid = (lo + hi) >> 1;
                if (points[mid].dist < d) { lo = mid + 1; } else { hi = mid; }
            }
            placed.push({ name: s.name, km: s.km, dist: d, point: points[lo] });
        });
        return placed;
    }

    function stationLabel(s) {
        return (s.name ? s.name + ' · ' : '') + formatKm(s.km * 1000);
    }

    function drawProfile(container, points, stations, onHover) {
        var withEle = points.filter(function (p) { return p.ele !== null; });
        if (withEle.length < 2) {
            return;
        }

        var W = 800, H = 190, padL = 44, padB = 22, padT = 22, padR = 10;
        var total = withEle[withEle.length - 1].dist || 1;
        var min = Infinity, max = -Infinity;
        withEle.forEach(function (p) {
            min = Math.min(min, p.ele);
            max = Math.max(max, p.ele);
        });
        if (max - min < 10) {
            max = min + 10;
        }

        var step = Math.max(1, Math.floor(withEle.length / 600));
        var sampled = [];
        for (var i = 0; i < withEle.length; i += step) {
            sampled.push(withEle[i]);
        }
        if (sampled[sampled.length - 1] !== withEle[withEle.length - 1]) {
            sampled.push(withEle[withEle.length - 1]);
        }

        function x(d) { return padL + (d / total) * (W - padL - padR); }
        function y(e) { return padT + (1 - (e - min) / (max - min)) * (H - padT - padB); }

        var line = sampled.map(function (p, idx) {
            return (idx ? 'L' : 'M') + x(p.dist).toFixed(1) + ' ' + y(p.ele).toFixed(1);
        }).join(' ');
        var area = line + ' L' + x(total).toFixed(1) + ' ' + (H - padB) + ' L' + padL + ' ' + (H - padB) + ' Z';

        var svg = svgEl('svg', {
            viewBox: '0 0 ' + W + ' ' + H,
            class: 'rsm-gpx__profile-svg',
            role: 'img',
            'aria-label': i18n.profile || 'Elevation profile'
        });
        svg.appendChild(svgEl('path', { d: area, class: 'rsm-gpx__profile-area' }));
        svg.appendChild(svgEl('path', { d: line, class: 'rsm-gpx__profile-line', fill: 'none' }));

        (stations || []).forEach(function (s) {
            var e = s.point.ele;
            if (e === null) {
                // Use the nearest point that has a height.
                var near = withEle[0];
                withEle.forEach(function (p) {
                    if (Math.abs(p.dist - s.dist) < Math.abs(near.dist - s.dist)) { near = p; }
                });
                e = near.ele;
            }
            var sx = x(s.dist), sy = y(e);
            var mark = svgEl('path', {
                d: 'M' + sx.toFixed(1) + ' ' + sy.toFixed(1) + ' L' + (sx - 7).toFixed(1) + ' ' + (sy - 14).toFixed(1) +
                    ' L' + (sx + 7).toFixed(1) + ' ' + (sy - 14).toFixed(1) + ' Z',
                class: 'rsm-gpx__station-mark'
            });
            var title = svgEl('title', {});
            title.textContent = stationLabel(s);
            mark.appendChild(title);
            svg.appendChild(mark);
        });

        [min, max].forEach(function (e) {
            var t = svgEl('text', { x: padL - 6, y: y(e) + 4, 'text-anchor': 'end', class: 'rsm-gpx__profile-label' });
            t.textContent = Math.round(e) + ' m';
            svg.appendChild(t);
        });
        var t0 = svgEl('text', { x: padL, y: H - 4, class: 'rsm-gpx__profile-label' });
        t0.textContent = '0 km';
        svg.appendChild(t0);
        var t1 = svgEl('text', { x: W - padR, y: H - 4, 'text-anchor': 'end', class: 'rsm-gpx__profile-label' });
        t1.textContent = formatKm(total);
        svg.appendChild(t1);

        var cursor = svgEl('line', { y1: padT, y2: H - padB, class: 'rsm-gpx__profile-cursor', visibility: 'hidden' });
        var tip = svgEl('text', { y: padT + 12, class: 'rsm-gpx__profile-tip', visibility: 'hidden' });
        svg.appendChild(cursor);
        svg.appendChild(tip);

        function move(clientX) {
            var rect = svg.getBoundingClientRect();
            var vx = (clientX - rect.left) / rect.width * W;
            var d = Math.max(0, Math.min(total, (vx - padL) / (W - padL - padR) * total));
            var lo = 0, hi = withEle.length - 1;
            while (lo < hi) {
                var mid = (lo + hi) >> 1;
                if (withEle[mid].dist < d) { lo = mid + 1; } else { hi = mid; }
            }
            var p = withEle[lo];
            var px = x(p.dist);
            cursor.setAttribute('x1', px);
            cursor.setAttribute('x2', px);
            cursor.setAttribute('visibility', 'visible');
            tip.textContent = formatKm(p.dist) + ' · ' + Math.round(p.ele) + ' m';
            var right = px > W * 0.7;
            tip.setAttribute('x', right ? px - 6 : px + 6);
            tip.setAttribute('text-anchor', right ? 'end' : 'start');
            tip.setAttribute('visibility', 'visible');
            onHover(p);
        }

        function leave() {
            cursor.setAttribute('visibility', 'hidden');
            tip.setAttribute('visibility', 'hidden');
            onHover(null);
        }

        svg.addEventListener('mousemove', function (e) { move(e.clientX); });
        svg.addEventListener('mouseleave', leave);
        svg.addEventListener('touchmove', function (e) {
            if (e.touches.length) { move(e.touches[0].clientX); }
        }, { passive: true });
        svg.addEventListener('touchend', leave);

        container.appendChild(svg);
    }

    function init(wrapper) {
        var url = wrapper.getAttribute('data-gpx-url');
        var mapEl = wrapper.querySelector('.rsm-gpx__map');
        var statsEl = wrapper.querySelector('.rsm-gpx__stats');
        var profileEl = wrapper.querySelector('.rsm-gpx__profile');

        // The map and the elevation profile are switched on separately, so
        // either container may be missing.
        if (!url || (!mapEl && !profileEl) || (mapEl && typeof L === 'undefined')) {
            return;
        }

        function fail() {
            wrapper.classList.add('rsm-gpx--error');
            (mapEl || statsEl).textContent = i18n.error || 'The route map could not be loaded.';
        }

        fetch(url, { credentials: 'same-origin' })
            .then(function (res) {
                if (!res.ok) { throw new Error('HTTP ' + res.status); }
                return res.text();
            })
            .then(function (text) {
                var points = parseGpx(text);
                if (points.length < 2) {
                    fail();
                    return;
                }

                var stations = [];
                try {
                    stations = placeStations(JSON.parse(wrapper.getAttribute('data-stations') || '[]'), points);
                } catch (e) {
                    stations = [];
                }

                if (stations.length) {
                    var legend = document.createElement('p');
                    legend.className = 'rsm-gpx__legend';
                    var icon = document.createElement('span');
                    icon.className = 'rsm-gpx__legend-icon';
                    icon.setAttribute('aria-hidden', 'true');
                    legend.appendChild(icon);
                    legend.appendChild(document.createTextNode(i18n.station || 'Station'));
                    wrapper.appendChild(legend);
                }

                var map = null;
                var hoverMarker = null;

                if (mapEl) {
                    var latlngs = points.map(function (p) { return [p.lat, p.lon]; });
                    map = L.map(mapEl, { scrollWheelZoom: false });
                    L.tileLayer(i18n.tileUrl, { maxZoom: 17, attribution: i18n.attribution }).addTo(map);

                    var route = L.polyline(latlngs, { className: 'rsm-gpx__route', weight: 4 }).addTo(map);
                    map.fitBounds(route.getBounds(), { padding: [20, 20] });

                    L.circleMarker(latlngs[0], { radius: 7, className: 'rsm-gpx__start' })
                        .bindTooltip(i18n.start || 'Start').addTo(map);
                    L.circleMarker(latlngs[latlngs.length - 1], { radius: 7, className: 'rsm-gpx__finish' })
                        .bindTooltip(i18n.finish || 'Finish').addTo(map);

                    hoverMarker = L.circleMarker(latlngs[0], { radius: 6, className: 'rsm-gpx__hover' });

                    stations.forEach(function (s) {
                        L.marker([s.point.lat, s.point.lon], {
                            icon: L.divIcon({ className: 'rsm-gpx__station', iconSize: [16, 14], iconAnchor: [8, 14] }),
                            keyboard: false
                        }).bindTooltip(stationLabel(s), { direction: 'top', offset: [0, -14] }).addTo(map);
                    });
                }

                var maxEle = null;
                points.forEach(function (p) {
                    if (p.ele !== null && (maxEle === null || p.ele > maxEle)) { maxEle = p.ele; }
                });

                var parts = [(i18n.distance || 'Distance') + ': ' + formatKm(points[points.length - 1].dist)];
                if (maxEle !== null) {
                    parts.push((i18n.ascent || 'Ascent') + ': ' + ascent(points) + ' m');
                    parts.push((i18n.maxAltitude || 'Max altitude') + ': ' + Math.round(maxEle) + ' m');
                }
                statsEl.textContent = parts.join(' · ');

                if (!profileEl) {
                    return;
                }

                drawProfile(profileEl, points, stations, function (p) {
                    if (!map) {
                        return;
                    }
                    if (p) {
                        hoverMarker.setLatLng([p.lat, p.lon]);
                        if (!map.hasLayer(hoverMarker)) { hoverMarker.addTo(map); }
                    } else if (map.hasLayer(hoverMarker)) {
                        map.removeLayer(hoverMarker);
                    }
                });
            })
            .catch(fail);
    }

    function boot() {
        var wrappers = document.querySelectorAll('.rsm-gpx[data-gpx-url]');
        for (var i = 0; i < wrappers.length; i++) {
            init(wrappers[i]);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
