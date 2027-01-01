(() => {
  // src/weather.js
  function condition(code, day) {
    if (code === 0) return day ? "sun" : "moon";
    if ([1, 2].includes(code)) return "partly";
    if (code === 3) return "cloud";
    if ([45, 48].includes(code)) return "fog";
    if ([71, 73, 75, 77, 85, 86].includes(code)) return "snow";
    if ([95, 96, 99].includes(code)) return "storm";
    if ([51, 53, 55, 56, 57, 61, 63, 65, 66, 67, 80, 81, 82].includes(code)) return "rain";
  }
  async function query(endpoint, params) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 1e4);
    try {
      const response = await fetch(endpoint + "?" + new URLSearchParams(params), {
        signal: controller.signal,
        credentials: "omit",
        referrerPolicy: "no-referrer",
        redirect: "error",
        cache: "no-store"
      });
      if (!response.ok) throw Error();
      return await response.json();
    } finally {
      clearTimeout(timer);
    }
  }
  async function localWeather({ latitude, longitude }) {
    const { current } = await query("https://api.open-meteo.com/v1/forecast", {
      latitude: latitude.toFixed(1),
      longitude: longitude.toFixed(1),
      current: "temperature_2m,weather_code,is_day"
    });
    const kind = condition(current.weather_code, current.is_day);
    if (!kind || !Number.isFinite(current.temperature_2m)) throw Error();
    return { kind, temperature: String(Math.round(current.temperature_2m)), provider: "open-meteo" };
  }
  async function locateWeather() {
    const { coords } = await new Promise((resolve, reject) => navigator.geolocation.getCurrentPosition(resolve, reject, {
      enableHighAccuracy: false,
      timeout: 1e4,
      maximumAge: 3e5
    }));
    return localWeather(coords);
  }

  // src/editor-weather.js
  (() => {
    const { createElement: h, useState } = wp.element;
    const { labels } = prismWeather;
    const empty = { kind: "", temperature: "", provider: "" };
    const key = "_prism_weather";
    function Weather({ value, onChange }) {
      const [city, setCity] = useState("");
      const [places, setPlaces] = useState([]);
      const [pending, setPending] = useState(false);
      const [message, status] = useState("");
      async function run(action) {
        if (pending) return;
        setPending(true);
        status("\u67E5\u8BE2\u4E2D\u2026");
        try {
          await action();
        } catch (e) {
          status(e.code === 1 ? "\u672A\u83B7\u5F97\u5B9A\u4F4D\u6743\u9650\uFF0C\u53EF\u641C\u7D22\u57CE\u5E02\u6216\u624B\u52A8\u586B\u5199\u3002" : "\u672A\u80FD\u83B7\u53D6\u5929\u6C14\uFF0C\u8BF7\u91CD\u8BD5\u6216\u624B\u52A8\u586B\u5199\u3002");
        } finally {
          setPending(false);
        }
      }
      async function search() {
        const { results = [] } = await query("https://geocoding-api.open-meteo.com/v1/search", {
          name: city.trim(),
          count: 5,
          language: "zh"
        });
        setPlaces(results);
        status(results.length ? "\u9009\u62E9\u57CE\u5E02\u83B7\u53D6\u5929\u6C14\u3002" : "\u6CA1\u6709\u5339\u914D\u7684\u57CE\u5E02\uFF0C\u8BF7\u6362\u4E2A\u540D\u79F0\u3002");
      }
      async function forecast(coords) {
        onChange(await (coords ? localWeather(coords) : locateWeather()));
        setCity("");
        setPlaces([]);
        status("\u5DF2\u586B\u5165\u5F53\u524D\u5929\u6C14\uFF0C\u4FDD\u5B58\u8BF4\u8BF4\u540E\u751F\u6548\u3002");
      }
      async function locate() {
        if (!navigator.geolocation || !window.isSecureContext) {
          status("\u6D4F\u89C8\u5668\u4E0D\u652F\u6301\u5B9A\u4F4D\u6216\u7AD9\u70B9\u672A\u542F\u7528 HTTPS\uFF0C\u8BF7\u641C\u7D22\u57CE\u5E02\u3002");
          return;
        }
        await forecast();
      }
      const manual = (change) => {
        status("");
        onChange({ ...value, ...change, provider: "" });
      };
      const button = (text, click, disabled = false) => h("button", { type: "button", className: "button", onClick: click, disabled: pending || disabled }, text);
      return h(
        "div",
        { className: "prism-editor-fields prism-note-weather" },
        h(
          "div",
          { className: "prism-weather-fields" },
          h("label", null, "\u5929\u6C14\u72B6\u51B5", h(
            "select",
            {
              value: value.kind,
              disabled: pending,
              onChange: (e) => e.target.value ? manual({ kind: e.target.value }) : manual(empty)
            },
            h("option", { value: "" }, "\u4E0D\u663E\u793A"),
            ...Object.entries(labels).map(([id, name]) => h("option", { key: id, value: id }, name))
          )),
          h("label", null, "\u6E29\u5EA6\uFF08\xB0C\uFF09", h("input", {
            type: "number",
            placeholder: "\u53EF\u9009",
            min: -100,
            max: 100,
            value: value.temperature,
            disabled: pending || !value.kind,
            onChange: (e) => manual({ temperature: e.target.value })
          }))
        ),
        h("p", null, "\u4FDD\u5B58\u67E5\u8BE2\u65F6\u7684\u5929\u6C14\u3002\u624B\u52A8\u586B\u5199\u65E0\u9700\u5B9A\u4F4D\uFF0C\u9009\u201C\u4E0D\u663E\u793A\u201D\u53EF\u6E05\u9664\u3002"),
        h("label", null, "\u6309\u57CE\u5E02\u67E5\u8BE2", h("input", {
          type: "search",
          value: city,
          placeholder: "\u8F93\u5165\u57CE\u5E02\u540D",
          disabled: pending,
          onChange: (e) => {
            setCity(e.target.value);
            setPlaces([]);
            status("");
          },
          onKeyDown: (e) => {
            if (e.key === "Enter" && !e.nativeEvent.isComposing) {
              e.preventDefault();
              if (city.trim().length >= 2) run(search);
            }
          }
        })),
        h(
          "div",
          { className: "prism-editor-actions" },
          button("\u641C\u7D22\u57CE\u5E02", () => run(search), city.trim().length < 2),
          button("\u4F7F\u7528\u5B9A\u4F4D", () => run(locate))
        ),
        message && h("p", { role: "status" }, message),
        places.length > 0 && h("div", { className: "prism-weather-results" }, ...places.map((place) => h(
          "button",
          { key: place.id, type: "button", className: "button-link", disabled: pending, onClick: () => run(() => forecast(place)) },
          [...new Set([place.name, place.admin1, place.country].filter(Boolean))].join(" \xB7 ")
        ))),
        h(
          "p",
          null,
          "\u67E5\u8BE2\u65F6\u4F1A\u5C06\u57CE\u5E02\u540D\u6216\u53D6\u6574\u5230 0.1\xB0 \u7684\u5750\u6807\u53D1\u7ED9 ",
          h("a", { href: "https://open-meteo.com/en/terms", target: "_blank", rel: "noopener noreferrer" }, "Open-Meteo"),
          "\u3002\u514D\u8D39\u63A5\u53E3\u4EC5\u9650\u975E\u5546\u4E1A\u7528\u9014\u3002\u7AD9\u70B9\u4E0D\u4FDD\u5B58\u4F4D\u7F6E\u3002"
        )
      );
    }
    function Block() {
      const value = wp.data.useSelect((select) => select("core/editor").getEditedPostAttribute("meta")?.[key], []);
      return h(
        wp.editor.PluginDocumentSettingPanel,
        { name: "snapshot", title: "\u5929\u6C14" },
        h(Weather, { value: value || empty, onChange: (next) => wp.data.dispatch("core/editor").editPost({ meta: { [key]: next } }) })
      );
    }
    function Classic() {
      const [value, setValue] = useState(prismWeather.value);
      return h(
        wp.element.Fragment,
        null,
        h(Weather, { value, onChange: setValue }),
        ...Object.entries(value).map(([field, v]) => h("input", { type: "hidden", key: field, name: "prism_weather[" + field + "]", value: v }))
      );
    }
    if (prismWeather.block) wp.plugins.registerPlugin("prism-note-weather", { render: Block });
    else wp.domReady(() => {
      const node = document.getElementById("prism-weather-editor");
      if (node) wp.element.createRoot(node).render(h(Classic));
    });
  })();
})();
