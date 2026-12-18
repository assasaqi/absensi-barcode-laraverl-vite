/// <reference types="vite/client" />
import type React from 'react';

type CustomElementProps = React.DetailedHTMLProps<React.HTMLAttributes<HTMLElement>, HTMLElement> & {
  disabled?: boolean;
  type?: 'button' | 'submit' | 'reset';
  form?: string;
  active?: boolean;
  'aria-selected'?: boolean | 'true' | 'false';
  children?: React.ReactNode;
};

declare module 'react' {
  namespace JSX {
    interface IntrinsicElements {
      'md-filled-button': CustomElementProps;
      'md-filled-tonal-button': CustomElementProps;
      'md-outlined-button': CustomElementProps;
      'md-text-button': CustomElementProps;
      'md-icon-button': CustomElementProps;
      'md-ripple': CustomElementProps;
      'md-tabs': CustomElementProps;
      'md-primary-tab': CustomElementProps;
      'md-divider': CustomElementProps;
    }
  }
}
