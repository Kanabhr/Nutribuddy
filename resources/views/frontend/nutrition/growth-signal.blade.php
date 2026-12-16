@extends('layouts.user-panel')
@section('title', 'Growth Adaptation Signals — NutriBuddy Kids')
@section('panel-page-class', 'panel-growth-signal')

@section('panel-content')

@push('styles')
<style>
.panel-growth-signal {
  --growth-bg: #FFFCF8;
  --growth-surface: #FFFFFF;
  --growth-ink: #281638;
  --growth-ink-strong: #0D0020;
  --growth-muted: #6B5879;
  --growth-purple: #622B98;
  --growth-pink: #FF4D8F;
  --growth-indigo: #6360E2;
  --growth-pink-line: #FFD6E8;
  --growth-lilac: #FBF5FF;
  --growth-cream: #FFF8E1;
}

.panel-growth-signal>.user-panel-page-hero {
  width: calc(100% - 64px);
  max-width: 1100px;
  margin-right: auto;
  margin-left: auto;
}

.growth-signals-page {
  width: 100%;
  max-width: 1100px;
  margin: 0 auto;
  padding: 8px 32px 56px;
  display: flex;
  flex-direction: column;
  gap: 18px;
  color: var(--growth-ink);
  font-family: 'Nunito', sans-serif;
  font-size: 16px;
  line-height: 1.55;
}

.growth-signals-head h1 {
  font-family: 'Fredoka', 'Fredoka One', sans-serif;
  font-weight: 600;
  font-size: clamp(30px, 4vw, 44px);
  line-height: 1.1;
  margin: 0;
  color: var(--growth-ink);
  text-wrap: balance;
}

.growth-signals-head p {
  margin: 8px 0 0;
  color: var(--growth-muted);
  max-width: 60ch;
}

.growth-signals-eyebrow {
  display: inline-block;
  background: var(--growth-cream);
  border-radius: 50px;
  padding: 3px 14px;
  font-weight: 800;
  font-size: 13px;
  color: var(--growth-purple);
  margin-bottom: 10px;
}

.growth-signals-topics {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.growth-signals-topic {
  background: var(--growth-surface);
  border: 1px solid var(--growth-pink-line);
  border-radius: 18px;
  overflow: hidden;
  box-shadow: 0 8px 24px rgba(46, 18, 74, .05);
}

.growth-signals-topic.open {
  border-color: var(--growth-purple);
}

.growth-signals-topic-button {
  width: 100%;
  display: flex;
  align-items: center;
  gap: 14px;
  text-align: left;
  background: none;
  border: 0;
  padding: 16px 18px;
  font: inherit;
  color: inherit;
  cursor: pointer;
}

.growth-signals-topic-number {
  flex: none;
  width: 38px;
  height: 38px;
  border-radius: 50%;
  display: grid;
  place-items: center;
  font-weight: 800;
  color: #fff;
  background: linear-gradient(135deg, var(--growth-pink), var(--growth-indigo));
}

.growth-signals-topic-text {
  flex: 1;
  min-width: 0;
}

.growth-signals-topic-title {
  display: block;
  font-weight: 800;
  font-size: 18px;
  color: var(--growth-ink-strong);
}

.growth-signals-topic-subtitle {
  display: block;
  font-size: 14px;
  color: var(--growth-muted);
}

.growth-signals-sign {
  flex: none;
  width: 30px;
  height: 30px;
  border-radius: 50%;
  display: grid;
  place-items: center;
  font-weight: 800;
  font-size: 20px;
  line-height: 1;
  color: var(--growth-purple);
  background: var(--growth-lilac);
}

.growth-signals-topic.open>.growth-signals-topic-button .growth-signals-sign {
  background: var(--growth-purple);
  color: #fff;
}

.growth-signals-topic-body {
  padding: 0 14px 16px;
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.growth-signals-subtopic {
  background: var(--growth-lilac);
  border-radius: 14px;
}

.growth-signals-subtopic.open {
  background: var(--growth-surface);
  border: 1px solid var(--growth-pink-line);
}

.growth-signals-subtopic-button {
  width: 100%;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  text-align: left;
  background: none;
  border: 0;
  padding: 12px 16px;
  font: inherit;
  font-weight: 800;
  font-size: 15.2px;
  color: var(--growth-ink-strong);
  cursor: pointer;
}

.growth-signals-subtopic-button .growth-signals-sign {
  width: 24px;
  height: 24px;
  font-size: 17px;
  background: var(--growth-surface);
}

.growth-signals-subtopic.open .growth-signals-subtopic-button .growth-signals-sign {
  background: var(--growth-pink);
  color: #fff;
}

.growth-signals-subtopic.doctor .growth-signals-subtopic-button {
  color: var(--growth-pink);
}

.growth-signals-subtopic-body {
  padding: 0 16px 14px;
}

.growth-signals-subtopic-body p {
  margin: 0;
}

.growth-signals-subtopic-body ul {
  margin: 0;
  padding-left: 20px;
  display: flex;
  flex-direction: column;
  gap: 5px;
}

.growth-signals-note {
  margin-top: 10px !important;
  font-size: 14px;
  color: var(--growth-muted);
}

.growth-signals-product {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 16px;
  align-items: center;
  justify-content: space-between;
  background: var(--growth-cream);
  border-radius: 14px;
  padding: 12px 16px;
}

.growth-signals-product small {
  display: block;
  color: var(--growth-muted);
}

.growth-signals-cta {
  background: var(--growth-purple);
  color: #fff;
  border: 0;
  border-radius: 30px;
  padding: 8px 20px;
  font-weight: 800;
  cursor: pointer;
}

.growth-signals-disclaimer {
  font-size: 13.5px;
  color: var(--growth-muted);
  border-top: 1px solid var(--growth-pink-line);
  padding-top: 14px;
  margin: 0;
}

.panel-growth-signal button:focus-visible {
  outline: 3px solid var(--growth-indigo);
  outline-offset: 2px;
}

.panel-growth-signal [hidden] {
  display: none !important;
}

@media (max-width: 900px) {
  .panel-growth-signal>.user-panel-page-hero {
    width: calc(100% - 44px);
    margin-right: auto;
    margin-left: auto;
  }

  .growth-signals-page {
    padding: 8px 22px 40px;
  }
}

@media (max-width: 600px) {
  .panel-growth-signal>.user-panel-page-hero {
    width: calc(100% - 32px);
  }

  .growth-signals-page {
    padding: 8px 16px 32px;
  }

  .growth-signals-topic-button {
    padding: 14px;
  }

  .growth-signals-topic-body {
    padding: 0 10px 12px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .panel-growth-signal *,
  .panel-growth-signal *::before,
  .panel-growth-signal *::after {
    animation: none !important;
    transition: none !important;
  }
}
</style>
@endpush

<div class="growth-signals-page">
  @include('partials.user-child-switcher', [
      'children' => $children ?? collect(),
      'activeChild' => $child ?? null,
      'statuses' => $childPlanStatuses ?? [],
      'routeBuilder' => fn ($option) => route('growth-signal', ['child_id' => $option->id]),
  ])

  <header class="growth-signals-head">
    <span class="growth-signals-eyebrow">For vegetarian families</span>
    <h1>Dadi's Ayurveda</h1>
    <p>Traditional food and routine support for ten everyday issues in a growing child. Tap a topic, then tap a heading inside it.</p>
  </header>

  <main class="growth-signals-topics" id="topics"></main>

  <p class="growth-signals-disclaimer">These are traditional Ayurvedic food and lifestyle practices shared for general wellness. They are not medical advice and do not diagnose, treat or cure any condition. Skip any food your child is allergic to, and consult your doctor for any health concern.</p>
</div>

@push('scripts')
<script>
const TOPICS = [
 {title:"Falls Sick Often",sub:"Colds, coughs and fevers again and again",
  notice:["A cold or cough every few weeks, mostly at season change","Slow recovery, with a cough that lingers after the fever goes","Missed school days and low appetite after each illness"],
  view:"Ayurveda links natural resistance (vyadhikshamatva) to ojas, the strength the body builds from well-digested food. Weak digestion, poor sleep and cold or packaged food are seen as lowering it.",
  foods:["Haldi doodh: a pinch of turmeric in a cup of warm milk at night","Amla: one fresh amla, or 1 tsp amla murabba, in winter","Tulsi: 3 to 4 leaves in warm water or in kadha","Ginger: a few drops of juice with honey, or grated in dal and sabzi","Chyawanprash: half to 1 tsp in the morning, as per the pack's age guidance"],
  reduce:["Cold drinks, ice cream and fridge-cold water, most of all at night","Curd at night","Packaged snacks in place of meals"],
  habit:"Warm water through the day and a fixed bedtime. Sleep is treated as one of the three pillars of health.",
  doctor:["Fever above 102°F, or any fever lasting more than 3 days","Fast or noisy breathing, or chest pulling in","More than 6 to 8 infections a year, or ear pain and ear discharge"],
  product:{name:"Multivitamin Immunity Gummies and Tasty Kadha",info:"Gummies: turmeric, amla, ginger, 4+ years. Kadha: 5+ years."}},
 {title:"Picky Eating and Low Appetite",sub:"Refuses food or eats very little",
  notice:["Says \"not hungry\" at meals but asks for snacks later","Eats only 3 or 4 favourite foods","Meals stretch beyond 30 to 40 minutes, often with a screen"],
  view:"Ayurveda calls this mandagni, a slow digestive fire. Eating before the last meal is digested, and constant snacking, are seen as keeping that fire low.",
  foods:["A thin slice of fresh ginger with a pinch of rock salt and a few drops of lemon, 15 minutes before lunch","Jeera water: half a teaspoon of cumin boiled in a glass of water, sipped warm","A pinch of hing and ajwain in dal and sabzi","1 tsp ghee on warm rice, roti or khichdi","Fresh buttermilk with roasted jeera at lunch"],
  reduce:["Milk, juice or biscuits within 2 hours before a meal","Grazing through the day","Force-feeding and screen-feeding"],
  habit:"Three meals and one or two snacks at fixed times, with a 2.5 to 3 hour gap and nothing but water in between.",
  doctor:["The child is dropping on their growth chart or looks pale and tired","Gagging, vomiting or pain while eating","Refusing whole food groups for months"]},
 {title:"Tummy Troubles",sub:"Constipation, gas and bloating",
  notice:["Hard stools, straining, or no motion for 2 to 3 days","Gas, a tight tummy or tummy ache after meals","Avoiding the toilet, at school most of all"],
  view:"Ayurveda links constipation and gas to excess vata, the dry and airy quality in the body. Dry snacks, low water, irregular meals and holding the urge are seen as raising it.",
  foods:["A glass of warm water on waking","8 to 10 black raisins soaked overnight, eaten in the morning with the water","1 tsp ghee in warm milk at night, or on meals","Saunf (fennel) after meals, and ajwain in parathas and dal","Papaya, ripe banana, and well-cooked vegetables with dal"],
  foodsNote:"Triphala and other laxative herbs are not listed here. They are given to children only on a practitioner's advice.",
  reduce:["Maida foods: biscuits, bread, noodles, bakery items","Chips and dry namkeen","Too much milk in place of meals"],
  habit:"Ten unhurried minutes on the toilet after breakfast every day, feet supported on a small stool.",
  doctor:["Blood in the stool, or severe tummy pain","Vomiting with a swollen tummy","Constipation lasting more than 2 weeks, or stool leaking in the underwear"]},
 {title:"Focus and Memory",sub:"Loses focus quickly or forgets lessons",
  notice:["Cannot sit with one task for more than a few minutes","Forgets lessons learnt the day before","Restless or dull by afternoon, mostly after a heavy or sugary snack"],
  view:"Ayurveda describes three parts of learning: grasping (dhi), retaining (dhriti) and recalling (smriti). Good sleep, a calm routine and nourishing fats are seen as feeding all three, and a group of herbs called medhya is traditionally used to support them.",
  foods:["4 to 5 almonds and 1 walnut, soaked overnight, in the morning","1 to 2 tsp cow ghee across the day's meals","Warm milk, with a pinch of turmeric or a strand of saffron","Amla, and seasonal fruit in place of packaged snacks","Brahmi and shankhpushpi: traditional medhya herbs, given through a tested product or a practitioner, not as home-made doses"],
  reduce:["Sugary breakfast items and packaged drinks before school or study","Screens during meals and in the last hour before bed","Late nights before school days"],
  habit:"A fixed study slot at the same time and place every day, after a 2-minute slow-breathing exercise.",
  doctor:["The class teacher reports the same concern for 6 months or more","Learning, speech or hearing appears behind the child's age","Sudden drop in school performance, or frequent headaches and squinting"],
  product:{name:"DHA + Brahmi Brain Gummies",info:"Contains brahmi. 4+ years."}},
 {title:"Sleep and Restlessness",sub:"Sleeps late, fights bedtime or wakes at night",
  notice:["Takes more than 30 minutes to fall asleep","Wakes at night or is hard to wake in the morning","Cranky or sleepy during the day"],
  view:"Ayurveda counts sleep (nidra) among the three pillars of health. Late screens, late heavy dinners and an irregular bedtime are seen as disturbing vata, which keeps the mind active at night.",
  foods:["A cup of warm milk 30 minutes before bed, with a small pinch of nutmeg (jaiphal)","A light, warm dinner such as khichdi, dal-rice or roti-sabzi with ghee","A ripe banana or 2 dates in the evening snack"],
  reduce:["Screens in the last hour before bed","Chocolate, cola, tea and sweets after 5 pm","Heavy, fried or late dinners"],
  habit:"Padabhyanga: massage the soles of the feet with warm sesame or coconut oil for 3 to 5 minutes at bedtime, then lights off at the same time every night. Dinner is finished at least 2 hours before that.",
  doctor:["Loud snoring, mouth breathing or pauses in breathing during sleep","Night terrors or sleepwalking that happen often","Sleep trouble that continues beyond a month despite a fixed routine"]},
 {title:"Height and Strength",sub:"Nourishing bones and muscles in the growing years",
  notice:["Clothes and shoes last longer than expected between sizes","Tires quickly in sports, or complains of leg aches","Eats enough to feel full, but meals are low in protein and calcium foods"],
  view:"Ayurveda treats childhood as the body's building stage. Food is said to nourish seven tissues in turn, including muscle (mamsa) and bone (asthi), and only well-digested, nourishing food reaches them.",
  foods:["Milk, curd or paneer at two meals a day","Ragi as porridge, roti or laddoo, 3 to 4 times a week","Sesame (til): 1 tsp as chikki, laddoo or chutney, more in winter","2 dates and a small handful of soaked nuts daily","Dal, chana, sprouts or paneer at every main meal, with 1 tsp ghee"],
  reduce:["Cola and packaged drinks","Fried and packaged snacks that fill the stomach before meals","Sitting indoors through the day"],
  habit:"One hour of outdoor play in daylight. Add abhyanga, a warm oil massage before the bath, 2 to 3 times a week: sesame oil in winter, coconut oil in summer.",
  doctor:["Height has not changed over 6 months, or the child is crossing down lines on the growth chart","Bone pain, bowed legs or frequent fractures","Much shorter than both parents' pattern would suggest"]},
 {title:"Low Energy and Tiredness",sub:"Tires fast or looks dull through the day",
  notice:["Tired or sleepy by mid-morning or after school","Avoids play that other children enjoy","Skips breakfast, or eats mostly biscuits, bread and packaged food"],
  view:"Ayurveda links energy to how well food is turned into rasa, the first nourishing fluid that feeds every tissue. Skipped breakfasts and food low in iron-rich, fresh ingredients are seen as leaving the body full but under-nourished.",
  foods:["2 dates, or a small piece of jaggery with roasted chana, as the mid-morning snack","Amla or lemon with meals, alongside dal and green vegetables","Beetroot, pomegranate and leafy greens through the week","Sattu drink in summer, ragi or til laddoo in winter","5 to 6 soaked black raisins in the morning"],
  reduce:["Tea or coffee, and milk taken together with main meals","Sugary drinks that give a quick lift and a quick drop","Skipped or rushed breakfasts"],
  habit:"A warm, freshly cooked breakfast within an hour of waking, before school.",
  doctor:["Pale lips, nails or inner eyelids, or breathlessness on mild play: ask for a haemoglobin test","Tiredness that continues beyond 2 weeks","Tiredness with fever, weight loss or excessive thirst"]},
 {title:"Mood, Anger and Screen Stress",sub:"Irritability, tantrums and restlessness",
  notice:["Quick anger or tears over small things","A meltdown when the phone or TV is taken away","Cannot sit still, more so in the evening"],
  view:"Ayurveda reads anger and irritability as excess pitta (heat) and restlessness as excess vata (movement). Spicy and packaged food, long screen hours and irregular meals and sleep are seen as raising both.",
  foods:["Cooling foods: ghee, coconut water, fresh coconut, cucumber, sweet seasonal fruit","1 tsp gulkand in milk or on its own, in summer","Saunf and mishri after meals","Warm milk at night","Brahmi: traditionally used for calmness, given through a tested product or a practitioner"],
  reduce:["Very spicy, fried and packaged food, and food colours","Cola, chocolate and sweets late in the day","Screen time above the family's agreed daily limit, and all screens at meals"],
  habit:"Five rounds of slow belly breathing together at bedtime, and one fixed screen-free hour of outdoor play every evening.",
  doctor:["The child hurts themselves or others","Low mood, withdrawal or loss of interest lasting more than 2 weeks","School refusal, or behaviour that changes suddenly"]},
 {title:"Skin, Hair and Teeth",sub:"Dry skin, dull hair and weak teeth",
  notice:["Dry, rough or itchy skin, more in winter","Dry hair, or more hair fall than usual","Cavities, or teeth that stain and chip easily"],
  view:"Ayurveda sees skin as a mirror of digestion and of the body's first nourishing fluid (rasa). Hair and teeth are linked to bone tissue (asthi), so foods that build bones are used for them too.",
  foods:["1 to 2 tsp ghee a day, and enough water","Amla in any form, and fresh curry leaves in tadka or chutney","Sesame (til) and soaked almonds","Milk, curd and ragi for teeth","Seasonal fruit and vegetables of different colours"],
  reduce:["Sticky sweets, toffees and frequent sugary snacks","Packaged juice and cola","Very hot baths and harsh soaps on dry skin"],
  habit:"Oil massage before the bath 2 to 3 times a week, with coconut oil in summer and sesame oil in winter, plus a weekly coconut-oil head massage. Brush twice a day and rinse the mouth after every meal.",
  doctor:["A rash that spreads, oozes or keeps the child awake with itching","Hair falling in round patches","Tooth pain, gum swelling or visible cavities: see a dentist"]},
 {title:"Seasonal Allergies and Breathing",sub:"Sneezing, sniffles or cough with dust and cold air",
  notice:["Morning sneezing, a runny or blocked nose","Symptoms that return with every season change, dust or cold food","A night-time or early-morning cough"],
  view:"Ayurveda links a runny nose and chest congestion to a build-up of kapha, the heavy and cool quality. The weeks when one season turns into the next (ritu sandhi) are seen as the time it flares.",
  foods:["Warm water through the day, and warm freshly cooked meals","Haldi doodh at night","Tulsi and ginger kadha, half a cup, during the change of season","A pinch of black pepper with 1 tsp honey; honey is never heated or added to hot liquid","Mulethi: a small piece in kadha for a few days at a time, not as a daily habit"],
  foodsNote:"Steam inhalation is left out on purpose. Hot-water steam is a common cause of burns in children.",
  reduce:["Cold drinks, ice cream and fridge-cold food","Curd and banana at night","Dust, incense and mosquito-coil smoke in the child's room"],
  habit:"A warm-water gargle after school for children who can gargle, and sun-dried bedding once a week.",
  doctor:["Wheezing, fast breathing or breathlessness: this needs care the same day","A cough that lasts more than 2 weeks, or wakes the child most nights","Swelling of lips or face, or hives after a food"],
  product:{name:"Tasty Kadha",info:"5+ years."}}
];

const SUBS = [
  ["What you may notice","notice"],["The Ayurveda view","view"],["Foods and herbs to add","foods"],
  ["What to reduce","reduce"],["Daily habit","habit"],["When to see a doctor","doctor"]
];
const el = (tag, cls, text) => { const e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; };

/* Opens one item and closes its siblings. Clicking the open item closes it. */
function toggle(item, siblings){
  const willOpen = !item.classList.contains("open");
  siblings.forEach(s => setOpen(s, false));
  setOpen(item, willOpen);
}
function setOpen(item, open){
  item.classList.toggle("open", open);
  const btn = item.querySelector(":scope > button");
  btn.setAttribute("aria-expanded", open);
  btn.querySelector(".growth-signals-sign").textContent = open ? "−" : "+";
  item.querySelector(":scope > div").hidden = !open;
}

const host = document.getElementById("topics");
const topicEls = [];
TOPICS.forEach((t, i) => {
  const topic = el("section","growth-signals-topic");
  const tb = el("button","growth-signals-topic-button"); tb.type = "button";
  const txt = el("span","growth-signals-topic-text"); txt.append(el("span","growth-signals-topic-title",t.title), el("span","growth-signals-topic-subtitle",t.sub));
  tb.append(el("span","growth-signals-topic-number",i + 1), txt, el("span","growth-signals-sign","+"));
  const body = el("div","growth-signals-topic-body"); body.hidden = true;
  const subEls = [];
  SUBS.forEach(([label, key]) => {
    const sub = el("div","growth-signals-subtopic" + (key === "doctor" ? " doctor" : ""));
    const sb = el("button","growth-signals-subtopic-button"); sb.type = "button"; sb.append(el("span",null,label), el("span","growth-signals-sign","+"));
    const sbody = el("div","growth-signals-subtopic-body"); sbody.hidden = true;
    const v = t[key];
    if (Array.isArray(v)) { const ul = el("ul"); v.forEach(x => ul.append(el("li",null,x))); sbody.append(ul); }
    else sbody.append(el("p",null,v));
    if (key === "foods" && t.foodsNote) sbody.append(el("p","growth-signals-note",t.foodsNote));
    sub.append(sb, sbody); body.append(sub); subEls.push(sub);
    sb.onclick = () => toggle(sub, subEls);
  });
  if (t.product) {
    const p = el("div","growth-signals-product"), d = el("div");
    d.append(el("strong",null,t.product.name), el("small",null,t.product.info));
    const cta = el("button","growth-signals-cta","View product"); cta.type = "button";
    p.append(d, cta); body.append(p);
  }
  topic.append(tb, body); host.append(topic); topicEls.push(topic);
  tb.onclick = () => { toggle(topic, topicEls); if (topic.classList.contains("open")) { subEls.forEach(s => setOpen(s, false)); setOpen(subEls[0], true); } };
  topic._subs = subEls;
});
/* Start with topic 1 and its first heading open */
setOpen(topicEls[0], true); setOpen(topicEls[0]._subs[0], true);
</script>
@endpush

@endsection
