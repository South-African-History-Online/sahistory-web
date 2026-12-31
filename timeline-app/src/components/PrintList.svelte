<script>
  import { flushSync } from 'svelte';
  import { timeline, formatDate } from '../state/timeline.svelte.js';

  /**
   * What goes on paper: a plain list of the next events from where the
   * reader is, or of the search matches. The Register is as tall as the
   * whole archive and would print about 1,400 pages.
   */

  let { currentYear = null } = $props();

  const LIMIT = 200;

  let printing = $state(false);

  $effect(() => {
    // Rows must exist before the browser lays out the paper, so flush now.
    const start = () => flushSync(() => {
      printing = true;
    });
    const end = () => {
      printing = false;
    };
    window.addEventListener('beforeprint', start);
    window.addEventListener('afterprint', end);
    return () => {
      window.removeEventListener('beforeprint', start);
      window.removeEventListener('afterprint', end);
    };
  });

  const list = $derived.by(() => {
    if (!printing) {
      return null;
    }
    if (timeline.visible) {
      return { total: timeline.visible.length, indexes: timeline.visible.slice(0, LIMIT) };
    }
    const first = currentYear === null ? 0 : timeline.firstIndexForYear(currentYear);
    const total = timeline.count - first;
    return { total, indexes: Array.from({ length: Math.min(LIMIT, total) }, (_, i) => first + i) };
  });
</script>

{#if list}
  <section class="tl-print">
    <h2>
      {#if timeline.visible}
        Events with &ldquo;{timeline.query}&rdquo; in the title
      {:else}
        Events from {timeline.years[list.indexes[0]]}
      {/if}
    </h2>
    {#if list.total > list.indexes.length}
      <p>The first {list.indexes.length} of {list.total.toLocaleString('en-ZA')} events.</p>
    {/if}
    <ul>
      {#each list.indexes as index (index)}
        <li>
          <span>{formatDate(timeline.dateInts[index], timeline.precisionCodes[index])}</span>
          {timeline.titles[index]}
        </li>
      {/each}
    </ul>
  </section>
{/if}

<style>
  .tl-print {
    display: none;
  }

  @media print {
    .tl-print {
      display: block;
    }

    h2 {
      margin-top: 1rem;
    }

    /* The theme keeps lists on one page; this one is longer than a page. */
    ul {
      break-inside: auto !important;
      list-style: none;
      margin: 0;
      padding: 0;
    }

    li {
      display: grid;
      grid-template-columns: 8em 1fr;
      gap: 1em;
      padding: 0.3em 0;
      border-bottom: 1px solid var(--border-default, #bdb9a6);
      break-inside: avoid;
    }
  }
</style>
