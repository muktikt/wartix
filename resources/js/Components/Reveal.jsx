import { motion, useReducedMotion } from 'framer-motion';

/**
 * Wraps content so it fades + slides into view the first time it scrolls
 * into the viewport. Use for stat cards, list rows, section headers, etc.
 *
 * <Reveal delay={0.1}><div>...</div></Reveal>
 */
export default function Reveal({ children, delay = 0, y = 12, className = '', once = true }) {
    const prefersReducedMotion = useReducedMotion();

    return (
        <motion.div
            initial={{ opacity: 0, y: prefersReducedMotion ? 0 : y }}
            whileInView={{ opacity: 1, y: 0 }}
            viewport={{ once, amount: 0.2 }}
            transition={{ duration: 0.28, delay, ease: [0.23, 1, 0.32, 1] }}
            className={className}
        >
            {children}
        </motion.div>
    );
}
