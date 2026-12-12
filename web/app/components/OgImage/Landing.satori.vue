<script setup lang="ts">
import { HERO_H1 } from '~/data/landing/hero'
</script>

<template>
  <div
    :style="{
      width: '1200px',
      boxSizing: 'border-box',
      height: '630px',
      display: 'flex',
      flexDirection: 'column',
      justifyContent: 'space-between',
      padding: '72px',
      backgroundColor: '#07090d',
      backgroundImage: 'radial-gradient(circle at 12% 8%, rgba(200,245,96,0.22), rgba(7,9,13,0) 45%), radial-gradient(circle at 92% 96%, rgba(79,216,255,0.22), rgba(7,9,13,0) 45%)',
      color: '#f4f6f8',
    }"
  >
    <div :style="{ display: 'flex', alignItems: 'center', fontSize: '34px', fontWeight: 700, color: '#c8f560' }">
      Trackr
    </div>
    <div :style="{ display: 'flex', flexDirection: 'column', fontSize: '84px', fontWeight: 700, lineHeight: 1.05, letterSpacing: '-2px' }">
      <div :style="{ display: 'flex', color: '#f4f6f8' }">
        {{ HERO_H1.lead }}
      </div>
      <div :style="{ display: 'flex', color: '#4fd8ff' }">
        {{ HERO_H1.tail }}
      </div>
    </div>
    <div :style="{ display: 'flex', fontSize: '30px', color: '#9aa4b2' }">
      trackr.bd
    </div>
  </div>
</template>
